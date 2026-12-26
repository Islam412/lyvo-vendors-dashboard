<?php

namespace App\Services;

use App\Models\User;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Throwable;

/**
 * Selectively wipes application data (catalog, taxonomy, vendors, imports,
 * activity and non-admin users) while keeping settings, roles, permissions and
 * superadmin accounts intact.
 */
class SystemResetService
{
    public const GROUP_PRODUCTS = 'products';
    public const GROUP_TAXONOMY = 'taxonomy';
    public const GROUP_VENDORS = 'vendors';
    public const GROUP_IMPORTS = 'imports';
    public const GROUP_ACTIVITY = 'activity';
    public const GROUP_USERS = 'users';

    public const GROUPS = [
        self::GROUP_PRODUCTS,
        self::GROUP_TAXONOMY,
        self::GROUP_VENDORS,
        self::GROUP_IMPORTS,
        self::GROUP_ACTIVITY,
        self::GROUP_USERS,
    ];

    /**
     * @return array<int, string>
     */
    public function groupKeys(): array
    {
        return self::GROUPS;
    }

    /**
     * Group metadata for the settings UI.
     *
     * @return array<string, array{key:string,label:string,description:string,icon:string,tone:string}>
     */
    public function groups(): array
    {
        $definitions = [
            self::GROUP_PRODUCTS => ['icon' => 'fas fa-box-open', 'tone' => 'tone-primary-bg'],
            self::GROUP_TAXONOMY => ['icon' => 'fas fa-sitemap', 'tone' => 'tone-info-bg'],
            self::GROUP_VENDORS  => ['icon' => 'fas fa-store', 'tone' => 'tone-warning-bg'],
            self::GROUP_IMPORTS  => ['icon' => 'fas fa-file-import', 'tone' => 'tone-primary-bg'],
            self::GROUP_ACTIVITY => ['icon' => 'fas fa-bell', 'tone' => 'tone-info-bg'],
            self::GROUP_USERS    => ['icon' => 'fas fa-users', 'tone' => 'tone-danger-bg'],
        ];

        $groups = [];

        foreach ($definitions as $key => $meta) {
            $groups[$key] = array_merge([
                'key'         => $key,
                'label'       => trans('admin.system_tools.groups.' . $key . '.title'),
                'description' => trans('admin.system_tools.groups.' . $key . '.description'),
            ], $meta);
        }

        return $groups;
    }

    /**
     * Row counts shown in the settings card for each group.
     *
     * @return array<string, int>
     */
    public function stats(?int $protectUserId = null): array
    {
        $superAdminIds = $this->superAdminIds();
        $protectedIds = array_values(array_unique(array_filter(array_merge(
            $superAdminIds,
            $protectUserId ? [(int) $protectUserId] : []
        ))));

        $usersQuery = Schema::hasTable('users') ? DB::table('users') : null;

        if ($usersQuery && $protectedIds) {
            $usersQuery->whereNotIn('id', $protectedIds);
        }

        return [
            self::GROUP_PRODUCTS => $this->tableCount('products'),
            self::GROUP_TAXONOMY => $this->tableCount('categories')
                + $this->tableCount('parent_collections')
                + $this->tableCount('collections'),
            self::GROUP_VENDORS  => $this->tableCount('vendors'),
            self::GROUP_IMPORTS  => $this->tableCount('product_imports')
                + $this->tableCount('product_image_imports'),
            self::GROUP_ACTIVITY => $this->tableCount('activity_log')
                + $this->tableCount('notifications')
                + $this->tableCount('jobs')
                + $this->tableCount('failed_jobs'),
            self::GROUP_USERS    => $usersQuery ? $usersQuery->count() : 0,
        ];
    }

    /**
     * IDs of accounts that must always be preserved (super flag or superadmin role).
     *
     * @return array<int, int>
     */
    public function superAdminIds(): array
    {
        if (!Schema::hasTable('users')) {
            return [];
        }

        $roleUserIds = [];

        if (Schema::hasTable('roles') && Schema::hasTable('role_user')) {
            $roleIds = DB::table('roles')->where('name', 'superadmin')->pluck('id')->all();

            if ($roleIds) {
                $roleUserIds = DB::table('role_user')->whereIn('role_id', $roleIds)->pluck('user_id')->all();
            }
        }

        return DB::table('users')
            ->where(function ($query) use ($roleUserIds) {
                $query->where('super', 1);

                if ($roleUserIds) {
                    $query->orWhereIn('id', $roleUserIds);
                }
            })
            ->pluck('id')
            ->map(function ($id) {
                return (int) $id;
            })
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Compute what would be wiped without keeping any changes.
     *
     * @param  array<int, string> $groups
     * @return array{success:bool,message:?string,report:?array}
     */
    public function preview(array $groups): array
    {
        return $this->reset($groups, null, true);
    }

    /**
     * Wipe selected data groups.
     *
     * @param  array<int, string> $groups
     * @return array{success:bool,message:?string,report:?array}
     */
    public function reset(array $groups, ?int $protectUserId = null, bool $dryRun = false): array
    {
        $groups = $this->normalizeGroups($groups);
        $superAdminIds = $this->superAdminIds();

        if (empty($superAdminIds)) {
            return [
                'success' => false,
                'message' => trans('admin.system_tools.no_superadmin'),
                'report'  => null,
            ];
        }

        $protectedIds = array_values(array_unique(array_merge(
            $superAdminIds,
            $protectUserId ? [(int) $protectUserId] : []
        )));

        DB::beginTransaction();

        try {
            $state = $this->perform($groups, $protectedIds);
        } catch (Throwable $exception) {
            DB::rollBack();

            throw $exception;
        }

        if ($dryRun) {
            DB::rollBack();

            return [
                'success' => true,
                'message' => null,
                'report'  => [
                    'groups' => $groups,
                    'tables' => $state['tables'],
                    'files'  => [],
                ],
            ];
        }

        DB::commit();

        $files = $this->cleanupFiles($state['cleanup']);

        return [
            'success' => true,
            'message' => null,
            'report'  => [
                'groups' => $groups,
                'tables' => $state['tables'],
                'files'  => $files,
            ],
        ];
    }

    /**
     * @param  array<int, string> $groups
     * @return array<int, string>
     */
    private function normalizeGroups(array $groups): array
    {
        $groups = array_map('strval', $groups);
        $invalid = array_diff($groups, self::GROUPS);

        if ($invalid) {
            throw new InvalidArgumentException('Unknown system reset group(s): ' . implode(', ', $invalid));
        }

        $normalized = array_values(array_filter(self::GROUPS, function ($group) use ($groups) {
            return in_array($group, $groups, true);
        }));

        if (empty($normalized)) {
            throw new InvalidArgumentException('At least one system reset group is required.');
        }

        return $normalized;
    }

    private function tableCount(string $table): int
    {
        return Schema::hasTable($table) ? DB::table($table)->count() : 0;
    }

    /**
     * Run all deletions inside the current transaction and return the report
     * plus deferred filesystem cleanup tasks.
     *
     * @param  array<int, string> $groups
     * @param  array<int, int>    $protectedIds
     * @return array{tables:array<string, int>, cleanup:array<string, mixed>}
     */
    private function perform(array $groups, array $protectedIds): array
    {
        $tables = [];
        $groupSet = array_flip($groups);

        $cleanup = [
            'product_paths'       => [],
            'clear_products_dir'  => false,
            'vendor_logos'        => [],
            'clear_vendors_dir'   => false,
            'clear_users_dir'     => false,
            'media'               => collect(),
        ];

        $vendorIds = [];

        if (isset($groupSet[self::GROUP_VENDORS]) && Schema::hasTable('vendors')) {
            $vendorIds = DB::table('vendors')->pluck('id')->map(function ($id) {
                return (int) $id;
            })->all();
        }

        $productIds = [];

        if (isset($groupSet[self::GROUP_PRODUCTS]) && Schema::hasTable('products')) {
            $productIds = DB::table('products')->pluck('id')->map(function ($id) {
                return (int) $id;
            })->all();
        }

        if ($vendorIds && Schema::hasTable('products')) {
            $vendorProductIds = DB::table('products')
                ->whereIn('vendor_id', $vendorIds)
                ->pluck('id')
                ->map(function ($id) {
                    return (int) $id;
                })
                ->all();

            $productIds = array_values(array_unique(array_merge($productIds, $vendorProductIds)));
        }

        $vendorUserIds = [];

        if ($vendorIds) {
            $vendorUserIds = DB::table('vendors')
                ->whereIn('id', $vendorIds)
                ->whereNotNull('user_id')
                ->pluck('user_id')
                ->map(function ($id) {
                    return (int) $id;
                })
                ->unique()
                ->values()
                ->all();
        }

        $userIdsToDelete = [];

        if (isset($groupSet[self::GROUP_USERS]) && Schema::hasTable('users')) {
            $userIdsToDelete = DB::table('users')
                ->whereNotIn('id', $protectedIds)
                ->pluck('id')
                ->map(function ($id) {
                    return (int) $id;
                })
                ->all();
        }

        if ($vendorUserIds) {
            $userIdsToDelete = array_values(array_unique(array_merge(
                $userIdsToDelete,
                array_values(array_diff($vendorUserIds, $protectedIds))
            )));
        }

        // 1. Products and everything that belongs to them.
        if ($productIds) {
            if (Schema::hasTable('products')) {
                $cleanup['product_paths'] = DB::table('products')
                    ->whereIn('id', $productIds)
                    ->whereNotNull('image')
                    ->pluck('image')
                    ->all();
            }

            if (Schema::hasTable('product_images')) {
                $cleanup['product_paths'] = array_merge(
                    $cleanup['product_paths'],
                    DB::table('product_images')->whereIn('product_id', $productIds)->pluck('path')->all()
                );
            }

            $cleanup['product_paths'] = array_values(array_unique(array_filter($cleanup['product_paths'])));

            $this->wipeTable($tables, 'product_image_imports', function ($query) use ($productIds) {
                $query->whereIn('product_id', $productIds);
            });
            $this->wipeTable($tables, 'product_import_changes', function ($query) use ($productIds) {
                $query->whereIn('product_id', $productIds);
            });

            if (Schema::hasTable('product_import_items')) {
                DB::table('product_import_items')
                    ->whereIn('product_id', $productIds)
                    ->update(['product_id' => null]);
            }

            $this->wipeTable($tables, 'product_images', function ($query) use ($productIds) {
                $query->whereIn('product_id', $productIds);
            });
            $this->wipeTable($tables, 'product_videos', function ($query) use ($productIds) {
                $query->whereIn('product_id', $productIds);
            });
            $this->wipeTable($tables, 'product_translations', function ($query) use ($productIds) {
                $query->whereIn('product_id', $productIds);
            });
            $this->wipeTable($tables, 'collection_product', function ($query) use ($productIds) {
                $query->whereIn('product_id', $productIds);
            });
            $this->wipeTable($tables, 'parent_collection_product', function ($query) use ($productIds) {
                $query->whereIn('product_id', $productIds);
            });
            $this->wipeTable($tables, 'products', function ($query) use ($productIds) {
                $query->whereIn('id', $productIds);
            });
        }

        // 2. Product import history and image download tracking.
        if (isset($groupSet[self::GROUP_IMPORTS])) {
            $this->wipeImportTables($tables);
        } elseif ($vendorIds && Schema::hasTable('product_imports')) {
            $importIds = DB::table('product_imports')
                ->whereIn('vendor_id', $vendorIds)
                ->pluck('id')
                ->all();

            if ($importIds) {
                $this->wipeTable($tables, 'product_import_changes', function ($query) use ($importIds) {
                    $query->whereIn('product_import_id', $importIds);
                });
                $this->wipeTable($tables, 'product_import_items', function ($query) use ($importIds) {
                    $query->whereIn('product_import_id', $importIds);
                });
                $this->wipeTable($tables, 'product_image_imports', function ($query) use ($importIds) {
                    $query->whereIn('product_import_id', $importIds);
                });
                $this->wipeTable($tables, 'product_imports', function ($query) use ($importIds) {
                    $query->whereIn('id', $importIds);
                });
            }
        }

        // 3. Taxonomy (categories -> parent collections -> collections).
        if (isset($groupSet[self::GROUP_TAXONOMY])) {
            $this->wipeTable($tables, 'collection_product');
            $this->wipeTable($tables, 'parent_collection_product');
            $this->wipeTable($tables, 'collections_translations');
            $this->wipeTable($tables, 'collections');
            $this->wipeTable($tables, 'parent_collections_translations');
            $this->wipeTable($tables, 'parent_collections');
            $this->wipeTable($tables, 'categories_translations');
            $this->wipeTable($tables, 'categories');
        }

        // 4. Vendors (their products and imports were collected above).
        if ($vendorIds) {
            if (Schema::hasTable('vendors')) {
                $cleanup['vendor_logos'] = DB::table('vendors')
                    ->whereIn('id', $vendorIds)
                    ->whereNotNull('logo')
                    ->pluck('logo')
                    ->all();
            }

            $this->wipeTable($tables, 'vendors', function ($query) use ($vendorIds) {
                $query->whereIn('id', $vendorIds);
            });

            $cleanup['clear_vendors_dir'] = true;
        }

        // 5. Activity logs, notifications, queues and non-protected tokens.
        if (isset($groupSet[self::GROUP_ACTIVITY])) {
            foreach ([
                'activity_log',
                'notifications',
                'jobs',
                'failed_jobs',
                'password_resets',
                'websocket_statistics_entries',
            ] as $table) {
                $this->wipeTable($tables, $table);
            }

            if (Schema::hasTable('personal_access_tokens')) {
                $this->wipeTable($tables, 'personal_access_tokens', function ($query) use ($protectedIds) {
                    $query->where(function ($query) use ($protectedIds) {
                        $query->where('tokenable_type', '!=', User::class)
                            ->orWhereNull('tokenable_type')
                            ->orWhereNotIn('tokenable_id', $protectedIds);
                    });
                });
            }
        }

        // 6. Users and their media/pivots.
        if (isset($groupSet[self::GROUP_USERS]) || $userIdsToDelete) {
            if (isset($groupSet[self::GROUP_USERS])) {
                $mediaScope = function ($query) use ($protectedIds) {
                    $query->where(function ($query) use ($protectedIds) {
                        $query->where('model_type', '!=', User::class)
                            ->orWhereNull('model_type')
                            ->orWhereNotIn('model_id', $protectedIds);
                    });
                };

                if (Schema::hasTable('media')) {
                    $mediaQuery = DB::table('media');
                    $mediaScope($mediaQuery);
                    $cleanup['media'] = $mediaQuery->get();
                    $this->wipeTable($tables, 'media', $mediaScope);
                }

                $this->wipeTable($tables, 'images', function ($query) use ($protectedIds) {
                    $query->where(function ($query) use ($protectedIds) {
                        $query->where('imageable_type', '!=', User::class)
                            ->orWhereNull('imageable_type')
                            ->orWhereNotIn('imageable_id', $protectedIds);
                    });
                });
            } elseif ($userIdsToDelete) {
                if (Schema::hasTable('media')) {
                    $cleanup['media'] = DB::table('media')
                        ->where('model_type', User::class)
                        ->whereIn('model_id', $userIdsToDelete)
                        ->get();

                    $this->wipeTable($tables, 'media', function ($query) use ($userIdsToDelete) {
                        $query->where('model_type', User::class)
                            ->whereIn('model_id', $userIdsToDelete);
                    });
                }

                $this->wipeTable($tables, 'images', function ($query) use ($userIdsToDelete) {
                    $query->where('imageable_type', User::class)
                        ->whereIn('imageable_id', $userIdsToDelete);
                });
            }

            if ($userIdsToDelete) {
                $this->wipeTable($tables, 'personal_access_tokens', function ($query) use ($userIdsToDelete) {
                    $query->where('tokenable_type', User::class)
                        ->whereIn('tokenable_id', $userIdsToDelete);
                });
                $this->wipeTable($tables, 'role_user', function ($query) use ($userIdsToDelete) {
                    $query->whereIn('user_id', $userIdsToDelete);
                });
                $this->wipeTable($tables, 'permission_user', function ($query) use ($userIdsToDelete) {
                    $query->whereIn('user_id', $userIdsToDelete);
                });

                if (Schema::hasTable('vendors')) {
                    DB::table('vendors')->whereIn('user_id', $userIdsToDelete)->update(['user_id' => null]);
                }

                if (Schema::hasTable('products')) {
                    DB::table('products')->whereIn('created_by', $userIdsToDelete)->update(['created_by' => null]);

                    if (Schema::hasColumn('products', 'external_upload_completed_by')) {
                        DB::table('products')
                            ->whereIn('external_upload_completed_by', $userIdsToDelete)
                            ->update(['external_upload_completed_by' => null]);
                    }
                }

                if (Schema::hasTable('product_imports')) {
                    DB::table('product_imports')->whereIn('user_id', $userIdsToDelete)->update(['user_id' => null]);
                }

                $this->wipeTable($tables, 'users', function ($query) use ($userIdsToDelete) {
                    $query->whereIn('id', $userIdsToDelete);
                });
            }

            if (isset($groupSet[self::GROUP_USERS])) {
                $cleanup['clear_users_dir'] = true;
            }
        }

        // 7. Decide which product/vendor files should be removed after commit.
        if (isset($groupSet[self::GROUP_PRODUCTS])) {
            $cleanup['clear_products_dir'] = true;
            $cleanup['product_paths'] = [];
        } elseif (!empty($cleanup['product_paths'])) {
            $remainingProducts = Schema::hasTable('products') ? DB::table('products')->count() : 0;

            if ($remainingProducts === 0) {
                $cleanup['clear_products_dir'] = true;
                $cleanup['product_paths'] = [];
            } else {
                $survivingPaths = collect();

                if (Schema::hasTable('products')) {
                    $survivingPaths = $survivingPaths->merge(
                        DB::table('products')->whereNotNull('image')->pluck('image')
                    );
                }

                if (Schema::hasTable('product_images')) {
                    $survivingPaths = $survivingPaths->merge(DB::table('product_images')->pluck('path'));
                }

                $cleanup['product_paths'] = array_values(array_diff(
                    array_unique($cleanup['product_paths']),
                    $survivingPaths->unique()->all()
                ));
            }
        }

        if (isset($groupSet[self::GROUP_VENDORS])) {
            $cleanup['clear_vendors_dir'] = true;
            $cleanup['vendor_logos'] = [];
        }

        return [
            'tables'  => $tables,
            'cleanup' => $cleanup,
        ];
    }

    private function wipeImportTables(array &$tables): void
    {
        $this->wipeTable($tables, 'product_import_changes');
        $this->wipeTable($tables, 'product_import_items');
        $this->wipeTable($tables, 'product_image_imports');
        $this->wipeTable($tables, 'product_imports');
    }

    private function wipeTable(array &$tables, string $table, ?Closure $scope = null): int
    {
        if (!Schema::hasTable($table)) {
            return 0;
        }

        $query = DB::table($table);

        if ($scope) {
            $scope($query);
        }

        $count = (clone $query)->count();

        if ($count > 0) {
            $query->delete();
        }

        $tables[$table] = ($tables[$table] ?? 0) + $count;

        return $count;
    }

    /**
     * Delete files after the database transaction has committed.
     *
     * @param  array<string, mixed> $cleanup
     * @return array<string, int>
     */
    private function cleanupFiles(array $cleanup): array
    {
        $files = [
            'product_images' => 0,
            'vendor_logos'   => 0,
            'user_avatars'   => 0,
            'media_files'    => 0,
        ];

        $publicDisk = Storage::disk('public');

        if (!empty($cleanup['clear_products_dir'])) {
            $files['product_images'] = $this->clearDirectory(
                $publicDisk->path(ProductImageNaming::DIRECTORY),
                ['.gitignore']
            );
        } elseif (!empty($cleanup['product_paths'])) {
            foreach ($cleanup['product_paths'] as $path) {
                if ($publicDisk->exists($path) && $publicDisk->delete($path)) {
                    $files['product_images']++;
                }
            }
        }

        if (!empty($cleanup['clear_vendors_dir'])) {
            $files['vendor_logos'] = $this->clearDirectory(public_path('uploads/vendors'), ['.gitignore']);
        } elseif (!empty($cleanup['vendor_logos'])) {
            foreach ($cleanup['vendor_logos'] as $logo) {
                $path = public_path('uploads/vendors/' . basename((string) $logo));

                if (File::isFile($path) && File::delete($path)) {
                    $files['vendor_logos']++;
                }
            }
        }

        if (!empty($cleanup['clear_users_dir'])) {
            $files['user_avatars'] = $this->clearDirectory(public_path('uploads/users'), ['default.jpg', '.gitignore']);
        }

        foreach (($cleanup['media'] ?? collect()) as $media) {
            $disk = $media->disk ?: 'public';

            if (Storage::disk($disk)->deleteDirectory((string) $media->id)) {
                $files['media_files']++;
            }

            if (!empty($media->conversions_disk) && $media->conversions_disk !== $disk) {
                Storage::disk($media->conversions_disk)->deleteDirectory((string) $media->id);
            }
        }

        return $files;
    }

    /**
     * Recursively delete the contents of a directory while keeping root files.
     */
    private function clearDirectory(string $path, array $keepFiles = []): int
    {
        if (!File::isDirectory($path)) {
            return 0;
        }

        $deleted = 0;

        foreach (File::files($path) as $file) {
            if (in_array($file->getFilename(), $keepFiles, true)) {
                continue;
            }

            if (File::delete($file->getPathname())) {
                $deleted++;
            }
        }

        foreach (File::directories($path) as $directory) {
            $deleted += $this->clearDirectory($directory);
            File::deleteDirectory($directory);
        }

        return $deleted;
    }
}
