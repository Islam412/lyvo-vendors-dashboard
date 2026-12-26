<?php

use App\Http\Controllers\Controller;
use App\Http\Controllers\Dashboard\AuthenticationController;
use App\Http\Controllers\Dashboard\CategoryController;
use App\Http\Controllers\Dashboard\CollectionController;
use App\Http\Controllers\Dashboard\ExternalSyncController;
use App\Http\Controllers\Dashboard\HomeController;
use App\Http\Controllers\Dashboard\ParentCollectionController;
use App\Http\Controllers\Dashboard\NotificationController;
use App\Http\Controllers\Dashboard\ProductController;
use App\Http\Controllers\Dashboard\ProductImportHistoryController;
use App\Http\Controllers\Dashboard\ProductImageImportController;
use App\Http\Controllers\Dashboard\ProfileController;
use App\Http\Controllers\Dashboard\RoleController;
use App\Http\Controllers\Dashboard\SettingController;
use App\Http\Controllers\Dashboard\StoreController;
use App\Http\Controllers\Dashboard\UserController;
use App\Http\Controllers\Dashboard\VendorController;
use App\Models\Setting;
use Illuminate\Support\Facades\Route;
use Mcamara\LaravelLocalization\Facades\LaravelLocalization;


/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
*/
// date_default_timezone_set(Setting::first()->time_zone);
Route::group(
    [
        'prefix' => LaravelLocalization::setLocale(),
        'middleware' => [ 'localeSessionRedirect', 'localizationRedirect', 'localeViewPath' ]
    ], function(){

        Route::group(['prefix' => 'dashboard', 'as'=>'dashboard.'], function(){
            Route::get('/login', [AuthenticationController::class, 'loginView'])->name('adminlogin')->middleware('guest:user');
            Route::post('/login', [AuthenticationController::class, 'login'])->middleware('guest:user');

            Route::post('/summernote_upload_image', [Controller::class, 'summernote_upload_image'])->name('summernote_upload_image');
        
            Route::group(['middleware' => 'auth:user'], function () {
                Route::get('/logout', [AuthenticationController::class, 'logout'])->name('logout');

                Route::group(['middleware' => 'vendor.active'], function () {
                Route::get('/', [HomeController::class, 'index'])->name('home');

                Route::group(['prefix' => 'notifications', 'as' => 'notifications.'], function () {
                    Route::get('/', [NotificationController::class, 'index'])->name('index');
                    Route::get('/feed', [NotificationController::class, 'feed'])->name('feed');
                    Route::post('/read-all', [NotificationController::class, 'readAll'])->name('readAll');
                    Route::get('{id}/read', [NotificationController::class, 'read'])->name('read');
                });
        
                Route::group(['prefix' => 'users', 'as'=>'users.'],function(){
                    Route::get('/', [UserController::class, 'index'])->name('index');
                    Route::get('/create', [UserController::class, 'create'])->name('create');
                    Route::post('/create', [UserController::class, 'store'])->name('store');
                    Route::get('{id}/edit', [UserController::class, 'edit'])->name('edit');
                    Route::post('{id}/edit', [UserController::class, 'update'])->name('update');
                    Route::get('{id}/destroy', [UserController::class, 'destroy'])->name('destroy');
                    Route::get('{id}/activity-logs', [UserController::class, 'activity_logs'])->name('activityLogs');
                    Route::get('/export', [UserController::class, 'export'])->name('export');

                });
            
                Route::group(['prefix' => 'roles', 'as'=>'roles.'],function(){
                    Route::get('/', [RoleController::class, 'index'])->name('index');
                    Route::get('/create', [RoleController::class, 'create'])->name('create');
                    Route::post('/create', [RoleController::class, 'store'])->name('store');
                    Route::get('{id}/edit', [RoleController::class, 'edit'])->name('edit');
                    Route::post('{id}/edit', [RoleController::class, 'update'])->name('update');
                    Route::get('{id}/destroy', [RoleController::class, 'destroy'])->name('destroy');
                });

                Route::group(['prefix' => 'categories', 'as'=>'categories.'],function(){
                    Route::get('/', [CategoryController::class, 'index'])->name('index');
                    Route::get('/import', [CategoryController::class, 'importView'])->name('import');
                    Route::get('/create', [CategoryController::class, 'create'])->name('create');
                    Route::post('/create', [CategoryController::class, 'store'])->name('store');
                    Route::get('{id}/edit', [CategoryController::class, 'edit'])->name('edit');
                    Route::post('{id}/edit', [CategoryController::class, 'update'])->name('update');
                    Route::get('{id}/destroy', [CategoryController::class, 'destroy'])->name('destroy');
                });

                Route::group(['prefix' => 'collections', 'as'=>'collections.'],function(){
                    Route::get('/', [CollectionController::class, 'index'])->name('index');
                    Route::get('/import', [CollectionController::class, 'importView'])->name('import');
                    Route::get('/create', [CollectionController::class, 'create'])->name('create');
                    Route::post('/create', [CollectionController::class, 'store'])->name('store');
                    Route::get('{id}/edit', [CollectionController::class, 'edit'])->name('edit');
                    Route::post('{id}/edit', [CollectionController::class, 'update'])->name('update');
                    Route::get('{id}/destroy', [CollectionController::class, 'destroy'])->name('destroy');
                });

                Route::group(['prefix' => 'parent-collections', 'as'=>'parent-collections.'],function(){
                    Route::get('/', [ParentCollectionController::class, 'index'])->name('index');
                    Route::get('/import', [ParentCollectionController::class, 'importView'])->name('import');
                    Route::get('/create', [ParentCollectionController::class, 'create'])->name('create');
                    Route::post('/create', [ParentCollectionController::class, 'store'])->name('store');
                    Route::get('{id}/edit', [ParentCollectionController::class, 'edit'])->name('edit');
                    Route::post('{id}/edit', [ParentCollectionController::class, 'update'])->name('update');
                    Route::get('{id}/destroy', [ParentCollectionController::class, 'destroy'])->name('destroy');
                });

                Route::group(['prefix' => 'sync', 'as' => 'sync.'], function () {
                    Route::get('/', [ExternalSyncController::class, 'index'])->name('index');
                    Route::post('/taxonomy/categories', [ExternalSyncController::class, 'categoryImport'])->name('categories.import');
                    Route::post('/taxonomy/parent-collections', [ExternalSyncController::class, 'parentCollectionImport'])->name('parent-collections.import');
                    Route::post('/taxonomy/collections', [ExternalSyncController::class, 'collectionImport'])->name('collections.import');
                    Route::post('/vendors/preview', [ExternalSyncController::class, 'vendorPreview'])->name('vendors.preview');
                    Route::post('/vendors/import', [ExternalSyncController::class, 'vendorImport'])->name('vendors.import');
                    Route::post('/products/start', [ExternalSyncController::class, 'productsStart'])->name('products.start');
                });

                Route::group(['prefix' => 'vendors', 'as'=>'vendors.'],function(){
                    Route::get('/', [VendorController::class, 'index'])->name('index');
                    Route::get('/create', [VendorController::class, 'create'])->name('create');
                    Route::post('/create', [VendorController::class, 'store'])->name('store');
                    Route::get('/import', [VendorController::class, 'importView'])->name('import');
                    Route::post('/import/preview', [VendorController::class, 'importPreview'])->name('import.preview');
                    Route::post('/import', [VendorController::class, 'import'])->name('import.store');
                    Route::get('/import/template', [VendorController::class, 'importTemplate'])->name('import.template');
                    Route::get('/export', [VendorController::class, 'export'])->name('export');
                    Route::get('{id}/edit', [VendorController::class, 'edit'])->name('edit');
                    Route::post('{id}/edit', [VendorController::class, 'update'])->name('update');
                    Route::get('{id}/destroy', [VendorController::class, 'destroy'])->name('destroy');
                });

                Route::group(['prefix' => 'products', 'as'=>'products.'],function(){
                    Route::get('/', [ProductController::class, 'index'])->name('index');
                    Route::get('/create', [ProductController::class, 'create'])->name('create');
                    Route::post('/create', [ProductController::class, 'store'])->name('store');
                    Route::get('/import', [ProductController::class, 'importView'])->name('import');
                    Route::post('/import/start', [ProductController::class, 'importStart'])->name('import.start');
                    Route::get('/import/{id}/progress', [ProductController::class, 'importProgress'])->name('import.progress');
                    Route::post('/import', [ProductController::class, 'import'])->name('import.store');
                    Route::get('/import/template', [ProductController::class, 'importTemplate'])->name('import.template');
                    Route::get('/external-upload/export', [ProductController::class, 'exportExternalUpload'])->name('external-upload.export');
                    Route::post('/external-upload/complete', [ProductController::class, 'completeExternalUpload'])->name('external-upload.complete');
                    Route::get('/import-history', [ProductImportHistoryController::class, 'index'])->name('import.history.index');
                    Route::get('/import-history/{id}', [ProductImportHistoryController::class, 'show'])->name('import.history.show');
                    Route::post('/import-history/{id}/rollback', [ProductImportHistoryController::class, 'rollback'])->name('import.history.rollback');
                    Route::get('/image-imports', [ProductImageImportController::class, 'index'])->name('image-imports.index');
                    Route::post('/image-imports/retry', [ProductImageImportController::class, 'retry'])->name('image-imports.retry');
                    Route::post('/image-imports/products/{id}/retry', [ProductImageImportController::class, 'retryProduct'])->name('image-imports.retry-product');
                    Route::get('/images', [ProductController::class, 'imageUploadView'])->name('images');
                    Route::post('/images', [ProductController::class, 'uploadImages'])->name('images.store');
                    Route::get('{id}/edit', [ProductController::class, 'edit'])->name('edit');
                    Route::post('{id}/edit', [ProductController::class, 'update'])->name('update');
                    Route::get('{id}/destroy', [ProductController::class, 'destroy'])->name('destroy');
                    Route::get('{id}', [ProductController::class, 'show'])->name('show');
                });

                Route::group(['prefix' => 'store', 'as'=>'store.'],function(){
                    Route::get('/', [StoreController::class, 'edit'])->name('edit');
                    Route::post('/', [StoreController::class, 'update'])->name('update');
                });

                Route::group(['prefix' => 'settings', 'as'=>'settings.'],function(){
                    Route::get('/edit', [SettingController::class, 'edit'])->name('edit');
                    Route::post('/edit', [SettingController::class, 'update'])->name('update');
                    Route::post('/system-tools/reset', [SettingController::class, 'resetSystem'])->name('system-tools.reset');
                    Route::post('/system-tools/dummy-data', [SettingController::class, 'generateDummyData'])->name('system-tools.dummy-data');
                });

                Route::group(['prefix' => 'profile', 'as'=>'profile.'],function(){
                    Route::get('/', [ProfileController::class, 'edit'])->name('edit');
                    Route::post('/', [ProfileController::class, 'update'])->name('update');
                });

                Route::post('/update_image', [ProfileController::class, 'update_image'])->name('upload.image');
                });
            });
        });

        Route::get('/test-pop-up', [HomeController::class, 'testPopUp'])->name('testPopUp');
        Route::get('/delete-popup', [HomeController::class, 'DeletePopup'])->name('DeletePopup');

});