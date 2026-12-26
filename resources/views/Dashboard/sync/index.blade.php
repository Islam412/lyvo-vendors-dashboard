@extends('layouts.admin')

@section('title', trans('admin.External System Sync'))

@section('style')
<style>
    .import-dropzone {
        border: 2px dashed #ced4da;
        border-radius: 10px;
        padding: 20px 16px;
        text-align: center;
        background: #f8f9fa;
        transition: border-color .18s ease, background .18s ease;
    }
    .import-dropzone.is-dragover {
        border-color: #007bff;
        background: #eef4ff;
    }
    .import-dropzone i {
        font-size: 34px;
        color: #8a939c;
        margin-bottom: 8px;
    }
    .import-stat {
        border-radius: 10px;
        padding: 10px 12px;
        color: #fff;
        text-align: center;
    }
    .import-stat h3 {
        margin: 0;
        font-size: 20px;
        font-weight: 800;
    }
    .import-stat small {
        opacity: .9;
        font-size: 12px;
    }
    .import-stat-total { background: #6c757d; }
    .import-stat-processed { background: #3b82f6; }
    .import-stat-created { background: #28a745; }
    .import-stat-updated { background: #17a2b8; }
    .import-stat-failed { background: #dc3545; }
    .import-stat-warnings { background: #ffc107; color: #212529; }
    .import-errors-table th,
    .import-errors-table td {
        font-size: 13px;
        vertical-align: middle;
    }
    .preview-scroll {
        max-height: 320px;
        overflow: auto;
    }
    #sync-progress-bar {
        transition: width .35s ease;
    }
</style>
@endsection

@section('content')
    <div class="content-header">
        <div class="row mb-2">
            <div class="col-sm-6">
                <h1 class="m-0">{{ trans('admin.External System Sync') }}</h1>
            </div>
            <div class="col-sm-6">
                <ol class="breadcrumb float-sm-right">
                    <li class="breadcrumb-item"><a href="{{ route('dashboard.home') }}">{{ trans('admin.Home') }}</a> / {{ trans('admin.External System Sync') }}</li>
                </ol>
            </div>
        </div>
    </div>

    <section class="content">
        <div class="callout callout-info">
            <h5 class="mb-2"><i class="fas fa-circle-info"></i> {{ trans('admin.External Sync instructions title') }}</h5>
            <ul class="mb-0 pl-3">
                <li>{{ trans('admin.External Sync instructions direction') }}</li>
                <li>{{ trans('admin.External Sync instructions order') }}</li>
                <li>{{ trans('admin.External Sync instructions matching') }}</li>
                <li>{{ trans('admin.External Sync instructions status') }}</li>
            </ul>
        </div>

        <div class="card card-primary mb-4">
            <div class="card-header">
                <h3 class="card-title"><i class="fas fa-sitemap"></i> {{ trans('admin.Sync Taxonomy') }}</h3>
            </div>
            <div class="card-body">
                <div class="callout callout-info py-2">
                    <small>{{ trans('admin.External Sync taxonomy columns') }}</small>
                </div>

                <div class="row">
                    <div class="col-lg-4 mb-3">
                        <div class="border rounded h-100 p-3">
                            <h6 class="mb-1"><span class="badge badge-primary">1</span> {{ trans('admin.Sync Categories') }}</h6>
                            <small class="text-muted d-block mb-2">{{ trans('admin.Categories file (category.xlsx)') }}</small>

                            @if (!$canSyncCategories)
                                <div class="alert alert-warning mb-0">{{ trans('admin.You do not have permission to sync taxonomies') }}</div>
                            @else
                                <div class="import-dropzone" id="categories-dropzone">
                                    <i class="fas fa-cloud-upload-alt"></i>
                                    <p class="mb-2">{{ trans('admin.Drag and drop the file here or click to select') }}</p>
                                    <label class="btn btn-outline-primary btn-sm mb-0" for="categories-file">
                                        <i class="fas fa-folder-open"></i> {{ trans('admin.Choose file') }}
                                    </label>
                                    <input type="file" id="categories-file" class="d-none" accept=".csv,.xlsx,.xls">
                                    <p class="mt-2 mb-0 text-muted" id="categories-file-name">{{ trans('admin.No file selected') }}</p>
                                </div>
                                <button type="button" id="categories-import-btn" class="btn btn-primary btn-block mt-3">
                                    <i class="fas fa-file-import"></i> {{ trans('admin.Import Categories') }}
                                </button>
                                <div class="mt-3" id="categories-result"></div>
                            @endif
                        </div>
                    </div>

                    <div class="col-lg-4 mb-3">
                        <div class="border rounded h-100 p-3">
                            <h6 class="mb-1"><span class="badge badge-primary">2</span> {{ trans('admin.Sync Parent Collections') }}</h6>
                            <small class="text-muted d-block mb-2">{{ trans('admin.Parent collections file (parentcollection.xlsx)') }}</small>

                            @if (!$canSyncParentCollections)
                                <div class="alert alert-warning mb-0">{{ trans('admin.You do not have permission to sync taxonomies') }}</div>
                            @else
                                <div class="import-dropzone" id="parent-collections-dropzone">
                                    <i class="fas fa-cloud-upload-alt"></i>
                                    <p class="mb-2">{{ trans('admin.Drag and drop the file here or click to select') }}</p>
                                    <label class="btn btn-outline-primary btn-sm mb-0" for="parent-collections-file">
                                        <i class="fas fa-folder-open"></i> {{ trans('admin.Choose file') }}
                                    </label>
                                    <input type="file" id="parent-collections-file" class="d-none" accept=".csv,.xlsx,.xls">
                                    <p class="mt-2 mb-0 text-muted" id="parent-collections-file-name">{{ trans('admin.No file selected') }}</p>
                                </div>
                                <button type="button" id="parent-collections-import-btn" class="btn btn-primary btn-block mt-3">
                                    <i class="fas fa-file-import"></i> {{ trans('admin.Import Parent Collections') }}
                                </button>
                                <div class="mt-3" id="parent-collections-result"></div>
                            @endif
                        </div>
                    </div>

                    <div class="col-lg-4 mb-3">
                        <div class="border rounded h-100 p-3">
                            <h6 class="mb-1"><span class="badge badge-primary">3</span> {{ trans('admin.Sync Collections') }}</h6>
                            <small class="text-muted d-block mb-2">{{ trans('admin.Collections file (collection.xlsx)') }}</small>

                            @if (!$canSyncCollections)
                                <div class="alert alert-warning mb-0">{{ trans('admin.You do not have permission to sync taxonomies') }}</div>
                            @else
                                <div class="import-dropzone" id="collections-dropzone">
                                    <i class="fas fa-cloud-upload-alt"></i>
                                    <p class="mb-2">{{ trans('admin.Drag and drop the file here or click to select') }}</p>
                                    <label class="btn btn-outline-primary btn-sm mb-0" for="collections-file">
                                        <i class="fas fa-folder-open"></i> {{ trans('admin.Choose file') }}
                                    </label>
                                    <input type="file" id="collections-file" class="d-none" accept=".csv,.xlsx,.xls">
                                    <p class="mt-2 mb-0 text-muted" id="collections-file-name">{{ trans('admin.No file selected') }}</p>
                                </div>
                                <button type="button" id="collections-import-btn" class="btn btn-primary btn-block mt-3">
                                    <i class="fas fa-file-import"></i> {{ trans('admin.Import Collections') }}
                                </button>
                                <div class="mt-3" id="collections-result"></div>
                            @endif
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="row">
            <div class="col-lg-5">
                <div class="card card-primary">
                    <div class="card-header">
                        <h3 class="card-title"><i class="fas fa-store"></i> {{ trans('admin.Sync Vendors') }}</h3>
                    </div>

                    <div class="card-body">
                        @if (!$canSyncVendors)
                            <div class="alert alert-warning mb-0">
                                {{ trans('admin.You do not have permission to update vendors') }}
                            </div>
                        @else
                            <div class="callout callout-info py-2">
                                <small>{{ trans('admin.External Sync vendors columns') }}</small>
                            </div>

                            <div class="form-group">
                                <label>{{ trans('admin.Vendor file (vendors.xlsx)') }}</label>
                                <div class="import-dropzone" id="vendors-dropzone">
                                    <i class="fas fa-cloud-upload-alt"></i>
                                    <p class="mb-2">{{ trans('admin.Drag and drop the file here or click to select') }}</p>
                                    <label class="btn btn-outline-primary btn-sm mb-0" for="vendors-file">
                                        <i class="fas fa-folder-open"></i> {{ trans('admin.Choose file') }}
                                    </label>
                                    <input type="file" id="vendors-file" class="d-none" accept=".csv,.xlsx,.xls">
                                    <p class="mt-2 mb-0 text-muted" id="vendors-file-name">{{ trans('admin.No file selected') }}</p>
                                </div>
                            </div>

                            <button type="button" id="vendors-preview-btn" class="btn btn-primary">
                                <i class="fas fa-eye"></i> {{ trans('admin.Preview') }}
                            </button>
                            <button type="button" id="vendors-confirm-btn" class="btn btn-success" style="display: none;">
                                <i class="fas fa-circle-check"></i> {{ trans('admin.Confirm import') }}
                            </button>

                            <div class="mt-3" id="vendors-preview-card" style="display: none;">
                                <div id="vendors-preview-stats" class="mb-2"></div>
                                <div class="table-responsive preview-scroll">
                                    <table class="table table-sm table-bordered import-errors-table mb-0">
                                        <thead>
                                        <tr>
                                            <th>{{ trans('admin.Row') }}</th>
                                            <th>{{ trans('admin.External ID') }}</th>
                                            <th>{{ trans('admin.Code') }}</th>
                                            <th>{{ trans('admin.Name') }}</th>
                                            <th>{{ trans('admin.Username') }}</th>
                                            <th>{{ trans('admin.Status') }}</th>
                                            <th>{{ trans('admin.Action') }}</th>
                                            <th>{{ trans('admin.Note') }}</th>
                                        </tr>
                                        </thead>
                                        <tbody id="vendors-preview-body"></tbody>
                                    </table>
                                </div>
                            </div>

                            <div class="mt-3" id="vendors-result"></div>
                        @endif
                    </div>
                </div>
            </div>

            <div class="col-lg-7">
                <div class="card card-primary">
                    <div class="card-header">
                        <h3 class="card-title"><i class="fas fa-box-open"></i> {{ trans('admin.Sync Products') }}</h3>
                    </div>

                    <div class="card-body">
                        <div class="callout callout-info py-2">
                            <small>{{ trans('admin.External Sync products columns') }}</small>
                        </div>

                        <div class="form-group">
                            <label>{{ trans('admin.Products file (products.xlsx)') }}</label>
                            <div class="import-dropzone" id="products-dropzone">
                                <i class="fas fa-cloud-upload-alt"></i>
                                <p class="mb-2">{{ trans('admin.Drag and drop the file here or click to select') }}</p>
                                <label class="btn btn-outline-primary btn-sm mb-0" for="products-file">
                                    <i class="fas fa-folder-open"></i> {{ trans('admin.Choose file') }}
                                </label>
                                <input type="file" id="products-file" class="d-none" accept=".csv,.xlsx,.xls">
                                <p class="mt-2 mb-0 text-muted" id="products-file-name">{{ trans('admin.No file selected') }}</p>
                            </div>
                        </div>

                        <button type="button" id="products-start-btn" class="btn btn-primary">
                            <i class="fas fa-arrows-rotate"></i> {{ trans('admin.Start products sync') }}
                        </button>

                        <div class="mt-3">
                            <div id="sync-progress-panel" class="d-none">
                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    <span class="badge badge-secondary" id="sync-progress-status">{{ trans('admin.Queued') }}</span>
                                    <small class="text-muted" id="sync-progress-connection">
                                        <i class="fas fa-sync-alt fa-spin"></i> {{ trans('admin.Polling updates') }}
                                    </small>
                                </div>

                                <div class="progress mb-3" style="height: 22px;">
                                    <div class="progress-bar progress-bar-striped progress-bar-animated bg-primary"
                                         id="sync-progress-bar" role="progressbar" style="width: 0%;"
                                         aria-valuemin="0" aria-valuemax="100" aria-valuenow="0">0%</div>
                                </div>

                                <div class="row">
                                    <div class="col-4 mb-2">
                                        <div class="import-stat import-stat-total">
                                            <h3 id="sync-progress-total">0</h3>
                                            <small>{{ trans('admin.Total rows') }}</small>
                                        </div>
                                    </div>
                                    <div class="col-4 mb-2">
                                        <div class="import-stat import-stat-processed">
                                            <h3 id="sync-progress-processed">0</h3>
                                            <small>{{ trans('admin.Processed') }}</small>
                                        </div>
                                    </div>
                                    <div class="col-4 mb-2">
                                        <div class="import-stat import-stat-created">
                                            <h3 id="sync-progress-created">0</h3>
                                            <small>{{ trans('admin.Created') }}</small>
                                        </div>
                                    </div>
                                    <div class="col-4 mb-2">
                                        <div class="import-stat import-stat-updated">
                                            <h3 id="sync-progress-updated">0</h3>
                                            <small>{{ trans('admin.Updated') }}</small>
                                        </div>
                                    </div>
                                    <div class="col-4 mb-2">
                                        <div class="import-stat import-stat-failed">
                                            <h3 id="sync-progress-failed">0</h3>
                                            <small>{{ trans('admin.Failed') }}</small>
                                        </div>
                                    </div>
                                    <div class="col-4 mb-2">
                                        <div class="import-stat import-stat-warnings">
                                            <h3 id="sync-progress-warnings">0</h3>
                                            <small>{{ trans('admin.Warnings') }}</small>
                                        </div>
                                    </div>
                                </div>

                                <p class="text-muted small mb-1">{{ trans('admin.Import is running in the background. Keep this page open to follow the progress.') }}</p>
                                <p class="text-muted small mb-0">{{ trans('admin.Make sure the queue worker and WebSocket server are running.') }}</p>
                            </div>

                            <div id="sync-result">
                                <div class="text-center text-muted py-4">
                                    <i class="fas fa-chart-simple" style="font-size: 36px;"></i>
                                    <p class="mt-2 mb-0">{{ trans('admin.No import has been run yet') }}</p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>
@endsection

@section('script')
<script src="https://cdn.jsdelivr.net/npm/xlsx@0.18.5/dist/xlsx.full.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/pusher-js@8.4.0/dist/web/pusher.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/laravel-echo@1.16.1/dist/echo.iife.js"></script>

<script type="text/javascript">
    (function () {
        const csrfToken = "{{ csrf_token() }}";

        const commonMessages = {
            noRows: @json(trans('admin.The file contains no rows')),
            unreadable: @json(trans('admin.Unable to read the file')),
            selectFile: @json(trans('admin.Please select a file to import')),
            failed: @json(trans('admin.Import failed')),
            importing: @json(trans('admin.Importing...')),
            previewing: @json(trans('admin.Previewing...')),
            preview: @json(trans('admin.Preview')),
            confirmImport: @json(trans('admin.Confirm import')),
            total: @json(trans('admin.Total rows')),
            created: @json(trans('admin.Created')),
            updated: @json(trans('admin.Updated')),
            failedCount: @json(trans('admin.Failed')),
            warnings: @json(trans('admin.Warnings')),
            row: @json(trans('admin.Row')),
            name: @json(trans('admin.Name')),
            message: @json(trans('admin.Message')),
            success: @json(trans('admin.success')),
            newLabel: @json(trans('admin.New')),
            updateLabel: @json(trans('admin.Update')),
            errorLabel: @json(trans('admin.Failed')),
            generatedPasswords: @json(trans('admin.Generated passwords')),
            noFile: @json(trans('admin.No file selected')),
        };

        function escapeHtml(value) {
            return String(value === null || value === undefined ? '' : value)
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#039;');
        }

        function isEmptyRow(row) {
            return Object.keys(row).every(function (key) {
                return String(row[key] === null || row[key] === undefined ? '' : row[key]).trim() === '';
            });
        }

        function readFile(file) {
            return new Promise(function (resolve, reject) {
                const reader = new FileReader();

                reader.onload = function (event) {
                    try {
                        if (typeof XLSX === 'undefined') {
                            throw new Error(commonMessages.unreadable);
                        }

                        const data = new Uint8Array(event.target.result);
                        const workbook = XLSX.read(data, { type: 'array' });
                        const sheetName = workbook.SheetNames[0];

                        if (!sheetName) {
                            resolve([]);
                            return;
                        }

                        const rows = XLSX.utils.sheet_to_json(workbook.Sheets[sheetName], {
                            defval: '',
                            raw: true,
                        });

                        resolve(rows.filter(function (row) { return !isEmptyRow(row); }));
                    } catch (error) {
                        reject(new Error(commonMessages.unreadable));
                    }
                };

                reader.onerror = function () {
                    reject(new Error(commonMessages.unreadable));
                };

                reader.readAsArrayBuffer(file);
            });
        }

        function postJson(url, payload) {
            return fetch(url, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                },
                body: JSON.stringify(payload),
            }).then(function (response) {
                return response.json().then(function (data) {
                    return { response: response, data: data };
                });
            });
        }

        function statBox(className, value, label) {
            return '<div class="col-6 mb-2">' +
                '<div class="import-stat ' + className + '">' +
                '<h3>' + value + '</h3>' +
                '<small>' + escapeHtml(label) + '</small>' +
                '</div></div>';
        }

        function showValidationErrors(box, messages, errors) {
            let html = '<div class="alert alert-danger mb-0"><strong>' + escapeHtml(messages.failed) + '</strong><ul class="mb-0 pl-3 mt-1">';

            Object.keys(errors).forEach(function (key) {
                errors[key].forEach(function (message) {
                    html += '<li>' + escapeHtml(message) + '</li>';
                });
            });

            html += '</ul></div>';
            box.innerHTML = html;
        }

        function bindDropzone(input, dropzone, nameLabel) {
            function setFileName() {
                nameLabel.textContent = input.files.length ? input.files[0].name : commonMessages.noFile;
            }

            input.addEventListener('change', setFileName);

            ['dragenter', 'dragover'].forEach(function (eventName) {
                dropzone.addEventListener(eventName, function (event) {
                    event.preventDefault();
                    dropzone.classList.add('is-dragover');
                });
            });

            ['dragleave', 'drop'].forEach(function (eventName) {
                dropzone.addEventListener(eventName, function (event) {
                    event.preventDefault();
                    dropzone.classList.remove('is-dragover');
                });
            });

            dropzone.addEventListener('drop', function (event) {
                const files = event.dataTransfer.files;

                if (files && files.length) {
                    input.files = files;
                    setFileName();
                }
            });
        }

        /* ============================ Taxonomy ============================ */
        function initTaxonomySync(config) {
            const fileInput = document.getElementById(config.inputId);
            const dropzone = document.getElementById(config.dropzoneId);
            const fileName = document.getElementById(config.nameId);
            const importBtn = document.getElementById(config.buttonId);
            const resultBox = document.getElementById(config.resultId);

            if (!fileInput || !dropzone || !importBtn || !resultBox) {
                return;
            }

            function setLoading(loading) {
                importBtn.disabled = loading;
                importBtn.innerHTML = loading
                    ? '<i class="fas fa-spinner fa-spin"></i> ' + escapeHtml(commonMessages.importing)
                    : '<i class="fas fa-file-import"></i> ' + escapeHtml(config.buttonLabel);
            }

            function renderResult(data) {
                let html = '<div class="row">';
                html += statBox('import-stat-total', data.total, commonMessages.total);
                html += statBox('import-stat-created', data.created, commonMessages.created);
                html += statBox('import-stat-updated', data.updated, commonMessages.updated);
                html += statBox('import-stat-failed', data.failed, commonMessages.failedCount);
                html += '</div>';

                if (data.errors && data.errors.length) {
                    html += '<div class="table-responsive mt-2">';
                    html += '<table class="table table-sm table-bordered import-errors-table mb-0">';
                    html += '<thead><tr><th style="width:56px">' + escapeHtml(commonMessages.row) + '</th><th>' + escapeHtml(commonMessages.name) + '</th><th>' + escapeHtml(commonMessages.message) + '</th></tr></thead><tbody>';
                    data.errors.forEach(function (error) {
                        html += '<tr>' +
                            '<td>' + escapeHtml(error.row) + '</td>' +
                            '<td>' + escapeHtml(error.name || '-') + '</td>' +
                            '<td class="text-danger">' + escapeHtml(error.message) + '</td>' +
                            '</tr>';
                    });
                    html += '</tbody></table></div>';
                } else {
                    html += '<div class="alert alert-success mt-2 mb-0"><i class="fas fa-circle-check"></i> ' + escapeHtml(commonMessages.success) + '</div>';
                }

                resultBox.innerHTML = html;
            }

            bindDropzone(fileInput, dropzone, fileName);

            fileInput.addEventListener('change', function () {
                resultBox.innerHTML = '';
            });

            importBtn.addEventListener('click', function () {
                const file = fileInput.files[0];

                if (!file) {
                    resultBox.innerHTML = '<div class="alert alert-danger mb-0">' + escapeHtml(commonMessages.selectFile) + '</div>';
                    return;
                }

                setLoading(true);
                resultBox.innerHTML = '<div class="text-center text-muted py-3"><i class="fas fa-spinner fa-spin" style="font-size: 28px;"></i><p class="mt-2 mb-0 small">' + escapeHtml(commonMessages.importing) + '</p></div>';

                readFile(file)
                    .then(function (rows) {
                        if (!rows.length) {
                            throw new Error(commonMessages.noRows);
                        }

                        return postJson(config.url, { rows: rows });
                    })
                    .then(function (result) {
                        if (result.response.status === 422 && result.data.errors) {
                            showValidationErrors(resultBox, commonMessages, result.data.errors);
                            return;
                        }

                        if (!result.response.ok) {
                            throw new Error(result.data.message || commonMessages.failed);
                        }

                        renderResult(result.data);
                    })
                    .catch(function (error) {
                        resultBox.innerHTML = '<div class="alert alert-danger mb-0">' + escapeHtml(error.message || commonMessages.failed) + '</div>';
                    })
                    .finally(function () {
                        setLoading(false);
                    });
            });
        }

        initTaxonomySync({
            inputId: 'categories-file',
            dropzoneId: 'categories-dropzone',
            nameId: 'categories-file-name',
            buttonId: 'categories-import-btn',
            resultId: 'categories-result',
            url: @json(route('dashboard.sync.categories.import')),
            buttonLabel: @json(trans('admin.Import Categories')),
        });

        initTaxonomySync({
            inputId: 'parent-collections-file',
            dropzoneId: 'parent-collections-dropzone',
            nameId: 'parent-collections-file-name',
            buttonId: 'parent-collections-import-btn',
            resultId: 'parent-collections-result',
            url: @json(route('dashboard.sync.parent-collections.import')),
            buttonLabel: @json(trans('admin.Import Parent Collections')),
        });

        initTaxonomySync({
            inputId: 'collections-file',
            dropzoneId: 'collections-dropzone',
            nameId: 'collections-file-name',
            buttonId: 'collections-import-btn',
            resultId: 'collections-result',
            url: @json(route('dashboard.sync.collections.import')),
            buttonLabel: @json(trans('admin.Import Collections')),
        });

        /* ============================ Vendors ============================ */
        (function () {
            const fileInput = document.getElementById('vendors-file');
            const dropzone = document.getElementById('vendors-dropzone');

            if (!fileInput || !dropzone) {
                return;
            }

            const fileName = document.getElementById('vendors-file-name');
            const previewBtn = document.getElementById('vendors-preview-btn');
            const confirmBtn = document.getElementById('vendors-confirm-btn');
            const previewCard = document.getElementById('vendors-preview-card');
            const previewStats = document.getElementById('vendors-preview-stats');
            const previewBody = document.getElementById('vendors-preview-body');
            const resultBox = document.getElementById('vendors-result');

            const previewUrl = @json(route('dashboard.sync.vendors.preview'));
            const importUrl = @json(route('dashboard.sync.vendors.import'));

            let parsedRows = [];

            function actionBadge(action) {
                if (action === 'create') {
                    return '<span class="badge badge-success">' + escapeHtml(commonMessages.newLabel) + '</span>';
                }
                if (action === 'update') {
                    return '<span class="badge badge-info">' + escapeHtml(commonMessages.updateLabel) + '</span>';
                }
                return '<span class="badge badge-danger">' + escapeHtml(commonMessages.errorLabel) + '</span>';
            }

            function renderPreview(data) {
                let stats = '<div class="row">';
                stats += statBox('import-stat-total', data.total, commonMessages.total);
                stats += statBox('import-stat-created', data.create, commonMessages.created);
                stats += statBox('import-stat-updated', data.update, commonMessages.updated);
                stats += statBox('import-stat-failed', data.failed, commonMessages.failedCount);
                stats += '</div>';
                previewStats.innerHTML = stats;

                let rows = '';
                (data.rows || []).forEach(function (row) {
                    const noteClass = row.action === 'error' ? 'text-danger' : 'text-muted';
                    rows += '<tr>' +
                        '<td>' + escapeHtml(row.row) + '</td>' +
                        '<td>' + escapeHtml(row.external_id || '-') + '</td>' +
                        '<td>' + escapeHtml(row.code || '-') + '</td>' +
                        '<td>' + escapeHtml(row.name) + '</td>' +
                        '<td>' + escapeHtml(row.username || row.email || '') + '</td>' +
                        '<td>' + escapeHtml(row.status) + '</td>' +
                        '<td>' + actionBadge(row.action) + '</td>' +
                        '<td class="' + noteClass + '">' + escapeHtml(row.message || '') + '</td>' +
                        '</tr>';
                });
                previewBody.innerHTML = rows;

                previewCard.style.display = '';
                confirmBtn.style.display = (data.create + data.update) > 0 ? '' : 'none';
            }

            function renderResult(data) {
                let html = '<div class="row">';
                html += statBox('import-stat-total', data.total, commonMessages.total);
                html += statBox('import-stat-created', data.created, commonMessages.created);
                html += statBox('import-stat-updated', data.updated, commonMessages.updated);
                html += statBox('import-stat-failed', data.failed, commonMessages.failedCount);
                html += '</div>';

                if (data.warnings && data.warnings.length) {
                    html += '<div class="alert alert-warning mt-2 mb-2">';
                    html += '<strong><i class="fas fa-triangle-exclamation"></i> ' + escapeHtml(commonMessages.warnings) + ' (' + data.warnings.length + ')</strong>';
                    html += '<ul class="mb-0 pl-3 mt-1">';
                    data.warnings.forEach(function (warning) {
                        html += '<li>' + escapeHtml(commonMessages.row) + ' ' + escapeHtml(warning.row) + ': ' + escapeHtml(warning.message) + '</li>';
                    });
                    html += '</ul></div>';
                }

                if (data.credentials && data.credentials.length) {
                    html += '<div class="alert alert-info mt-2 mb-2"><strong><i class="fas fa-key"></i> ' + escapeHtml(commonMessages.generatedPasswords) + '</strong>';
                    html += '<div class="table-responsive mt-2"><table class="table table-sm table-bordered import-errors-table mb-0">';
                    html += '<thead><tr><th>' + escapeHtml(commonMessages.row) + '</th><th>' + escapeHtml(@json(trans('admin.Code'))) + '</th><th>' + escapeHtml(@json(trans('admin.Username'))) + '</th><th>' + escapeHtml(@json(trans('admin.Password'))) + '</th></tr></thead><tbody>';
                    data.credentials.forEach(function (cred) {
                        html += '<tr>' +
                            '<td>' + escapeHtml(cred.row) + '</td>' +
                            '<td>' + escapeHtml(cred.code) + '</td>' +
                            '<td>' + escapeHtml(cred.username) + '</td>' +
                            '<td><code>' + escapeHtml(cred.password) + '</code></td>' +
                            '</tr>';
                    });
                    html += '</tbody></table></div></div>';
                }

                if (data.errors && data.errors.length) {
                    html += '<div class="table-responsive mt-2">';
                    html += '<table class="table table-sm table-bordered import-errors-table mb-0">';
                    html += '<thead><tr><th style="width:60px">' + escapeHtml(commonMessages.row) + '</th><th>' + escapeHtml(commonMessages.name) + '</th><th>' + escapeHtml(commonMessages.message) + '</th></tr></thead><tbody>';
                    data.errors.forEach(function (error) {
                        html += '<tr>' +
                            '<td>' + escapeHtml(error.row) + '</td>' +
                            '<td>' + escapeHtml(error.name) + '</td>' +
                            '<td class="text-danger">' + escapeHtml(error.message) + '</td>' +
                            '</tr>';
                    });
                    html += '</tbody></table></div>';
                }

                if (!data.errors || !data.errors.length) {
                    html += '<div class="alert alert-success mt-2 mb-0"><i class="fas fa-circle-check"></i> ' + escapeHtml(commonMessages.success) + '</div>';
                }

                resultBox.innerHTML = html;
            }

            function setPreviewLoading(loading) {
                previewBtn.disabled = loading;
                previewBtn.innerHTML = loading
                    ? '<i class="fas fa-spinner fa-spin"></i> ' + escapeHtml(commonMessages.previewing)
                    : '<i class="fas fa-eye"></i> ' + escapeHtml(commonMessages.preview);
            }

            function setConfirmLoading(loading) {
                confirmBtn.disabled = loading;
                confirmBtn.innerHTML = loading
                    ? '<i class="fas fa-spinner fa-spin"></i> ' + escapeHtml(commonMessages.importing)
                    : '<i class="fas fa-circle-check"></i> ' + escapeHtml(commonMessages.confirmImport);
            }

            fileInput.addEventListener('change', function () {
                parsedRows = [];
                confirmBtn.style.display = 'none';
                previewCard.style.display = 'none';
                resultBox.innerHTML = '';
            });

            bindDropzone(fileInput, dropzone, fileName);

            previewBtn.addEventListener('click', function () {
                const file = fileInput.files[0];

                if (!file) {
                    resultBox.innerHTML = '<div class="alert alert-danger mb-0">' + escapeHtml(commonMessages.selectFile) + '</div>';
                    return;
                }

                setPreviewLoading(true);
                resultBox.innerHTML = '<div class="text-center text-muted py-4"><i class="fas fa-spinner fa-spin" style="font-size: 30px;"></i><p class="mt-2 mb-0">' + escapeHtml(commonMessages.previewing) + '</p></div>';

                readFile(file)
                    .then(function (rows) {
                        if (!rows.length) {
                            throw new Error(commonMessages.noRows);
                        }

                        parsedRows = rows;

                        return postJson(previewUrl, { rows: parsedRows });
                    })
                    .then(function (result) {
                        if (result.response.status === 422 && result.data.errors) {
                            showValidationErrors(resultBox, commonMessages, result.data.errors);
                            return;
                        }

                        if (!result.response.ok) {
                            throw new Error(result.data.message || commonMessages.failed);
                        }

                        renderPreview(result.data);
                        resultBox.innerHTML = '';
                    })
                    .catch(function (error) {
                        resultBox.innerHTML = '<div class="alert alert-danger mb-0">' + escapeHtml(error.message || commonMessages.failed) + '</div>';
                    })
                    .finally(function () {
                        setPreviewLoading(false);
                    });
            });

            confirmBtn.addEventListener('click', function () {
                if (!parsedRows.length) {
                    return;
                }

                setConfirmLoading(true);
                resultBox.innerHTML = '<div class="text-center text-muted py-4"><i class="fas fa-spinner fa-spin" style="font-size: 30px;"></i><p class="mt-2 mb-0">' + escapeHtml(commonMessages.importing) + '</p></div>';

                postJson(importUrl, { rows: parsedRows })
                    .then(function (result) {
                        if (result.response.status === 422 && result.data.errors) {
                            showValidationErrors(resultBox, commonMessages, result.data.errors);
                            return;
                        }

                        if (!result.response.ok) {
                            throw new Error(result.data.message || commonMessages.failed);
                        }

                        renderResult(result.data);
                        confirmBtn.style.display = 'none';
                        previewCard.style.display = 'none';
                    })
                    .catch(function (error) {
                        resultBox.innerHTML = '<div class="alert alert-danger mb-0">' + escapeHtml(error.message || commonMessages.failed) + '</div>';
                    })
                    .finally(function () {
                        setConfirmLoading(false);
                    });
            });
        })();

        /* ============================ Products ============================ */
        (function () {
            const fileInput = document.getElementById('products-file');
            const dropzone = document.getElementById('products-dropzone');
            const fileName = document.getElementById('products-file-name');
            const startBtn = document.getElementById('products-start-btn');
            const progressPanel = document.getElementById('sync-progress-panel');
            const resultBox = document.getElementById('sync-result');

            const startUrl = @json(route('dashboard.sync.products.start'));

            const pusherKey = @json(config('broadcasting.connections.pusher.key'));
            const pusherCluster = @json(config('broadcasting.connections.pusher.options.cluster', 'mt1'));
            const pusherPort = @json((int) config('broadcasting.connections.pusher.options.port', 6001));
            const pusherScheme = @json(config('broadcasting.connections.pusher.options.scheme', 'http'));
            const forceTLS = pusherScheme === 'https';

            const messages = Object.assign({}, commonMessages, {
                starting: @json(trans('admin.Starting import...')),
                startLabel: @json(trans('admin.Start products sync')),
                wsConnected: @json(trans('admin.WebSocket connected')),
                polling: @json(trans('admin.Polling updates')),
                queuedMessage: @json(trans('admin.Import is queued and waiting for the queue worker.')),
                titleCol: @json(trans('admin.Title')),
                statuses: {
                    pending: @json(trans('admin.Queued')),
                    running: @json(trans('admin.Running')),
                    completed: @json(trans('admin.Completed')),
                    failed: @json(trans('admin.Failed')),
                },
            });

            let currentImport = null;
            let pollTimer = null;
            let echo = null;
            let finished = false;

            function normalizeRow(row) {
                const out = {};

                Object.keys(row).forEach(function (key) {
                    const normalizedKey = String(key).replace(/^\uFEFF/, '').trim().toLowerCase();
                    out[normalizedKey] = row[key];
                });

                return out;
            }

            function resetFileState() {
                progressPanel.classList.add('d-none');
                resultBox.innerHTML = '<div class="text-center text-muted py-4"><i class="fas fa-chart-simple" style="font-size: 36px;"></i><p class="mt-2 mb-0">' + escapeHtml(@json(trans('admin.No import has been run yet'))) + '</p></div>';
            }

            function setLoading(loading, label) {
                startBtn.disabled = loading;
                startBtn.innerHTML = loading
                    ? '<i class="fas fa-spinner fa-spin"></i> ' + escapeHtml(label || messages.importing)
                    : '<i class="fas fa-arrows-rotate"></i> ' + escapeHtml(messages.startLabel);
            }

            function showError(message) {
                progressPanel.classList.add('d-none');
                resultBox.innerHTML = '<div class="alert alert-danger mb-0"><i class="fas fa-circle-exclamation"></i> ' + escapeHtml(message) + '</div>';
            }

            function renderResult(data) {
                let html = '<div class="row">';
                html += statBox('import-stat-total', data.total, messages.total);
                html += statBox('import-stat-created', data.created, messages.created);
                html += statBox('import-stat-updated', data.updated, messages.updated);
                html += statBox('import-stat-failed', data.failed, messages.failedCount);
                html += '</div>';

                if (data.warnings && data.warnings.length) {
                    html += '<div class="alert alert-warning mt-2 mb-2">';
                    html += '<strong><i class="fas fa-triangle-exclamation"></i> ' + escapeHtml(messages.warnings) + ' (' + data.warnings.length + ')</strong>';
                    html += '<ul class="mb-0 pl-3 mt-1">';
                    data.warnings.forEach(function (warning) {
                        html += '<li>' + escapeHtml(messages.row) + ' ' + escapeHtml(warning.row) + ': ' + escapeHtml(warning.message) + '</li>';
                    });
                    html += '</ul></div>';
                }

                if (data.errors && data.errors.length) {
                    html += '<div class="table-responsive mt-2">';
                    html += '<table class="table table-sm table-bordered import-errors-table mb-0">';
                    html += '<thead><tr><th style="width:70px">' + escapeHtml(messages.row) + '</th><th>' + escapeHtml(messages.titleCol) + '</th><th>' + escapeHtml(messages.message) + '</th></tr></thead><tbody>';

                    data.errors.forEach(function (error) {
                        html += '<tr>' +
                            '<td>' + escapeHtml(error.row) + '</td>' +
                            '<td>' + escapeHtml(error.title) + '</td>' +
                            '<td class="text-danger">' + escapeHtml(error.message) + '</td>' +
                            '</tr>';
                    });

                    html += '</tbody></table></div>';
                }

                if (!data.errors || !data.errors.length) {
                    html += '<div class="alert alert-success mt-2 mb-0"><i class="fas fa-circle-check"></i> ' + escapeHtml(messages.success) + '</div>';
                }

                progressPanel.classList.add('d-none');
                resultBox.innerHTML = html;
            }

            function normalizeProgress(data) {
                return {
                    status: data.status || data.state || 'pending',
                    total: Number(data.total || 0),
                    processed: Number(data.processed || 0),
                    created: Number(data.created || 0),
                    updated: Number(data.updated || 0),
                    failed: Number(data.failed || 0),
                    warning_count: Number(data.warning_count || 0),
                    percent: Number(data.percent || 0),
                    finished: !!data.finished,
                };
            }

            function setConnectionBadge(connected) {
                const badge = document.getElementById('sync-progress-connection');

                if (!badge) {
                    return;
                }

                badge.innerHTML = connected
                    ? '<i class="fas fa-bolt text-success"></i> ' + escapeHtml(messages.wsConnected)
                    : '<i class="fas fa-sync-alt fa-spin"></i> ' + escapeHtml(messages.polling);
            }

            function renderProgress(progress) {
                const statusBadge = document.getElementById('sync-progress-status');
                const bar = document.getElementById('sync-progress-bar');

                if (statusBadge) {
                    const labels = {
                        pending: messages.statuses.pending,
                        running: messages.statuses.running,
                        completed: messages.statuses.completed,
                        failed: messages.statuses.failed,
                    };
                    const classes = {
                        pending: 'badge-secondary',
                        running: 'badge-info',
                        completed: 'badge-success',
                        failed: 'badge-danger',
                    };

                    statusBadge.className = 'badge ' + (classes[progress.status] || 'badge-secondary');
                    statusBadge.textContent = labels[progress.status] || progress.status;
                }

                if (bar) {
                    const percent = Math.max(0, Math.min(100, progress.percent));
                    bar.style.width = percent + '%';
                    bar.setAttribute('aria-valuenow', String(percent));
                    bar.textContent = percent + '%';

                    if (progress.status === 'failed') {
                        bar.className = 'progress-bar bg-danger';
                    } else if (progress.status === 'completed') {
                        bar.className = 'progress-bar bg-success';
                    } else {
                        bar.className = 'progress-bar progress-bar-striped progress-bar-animated bg-primary';
                    }
                }

                document.getElementById('sync-progress-total').textContent = progress.total;
                document.getElementById('sync-progress-processed').textContent = progress.processed;
                document.getElementById('sync-progress-created').textContent = progress.created;
                document.getElementById('sync-progress-updated').textContent = progress.updated;
                document.getElementById('sync-progress-failed').textContent = progress.failed;
                document.getElementById('sync-progress-warnings').textContent = progress.warning_count;
            }

            function handleProgress(data) {
                if (finished || !currentImport) {
                    return;
                }

                const progress = normalizeProgress(data);
                renderProgress(progress);

                if (progress.status === 'pending') {
                    resultBox.innerHTML = '<div class="text-center text-muted py-3"><i class="fas fa-hourglass-half" style="font-size: 30px;"></i><p class="mt-2 mb-0 small">' + escapeHtml(messages.queuedMessage) + '</p></div>';
                }

                if (progress.finished) {
                    finalizeImport();
                }
            }

            function pollProgress() {
                if (!currentImport || finished) {
                    return;
                }

                fetch(currentImport.progressUrl, {
                    headers: { 'Accept': 'application/json' },
                })
                    .then(function (response) {
                        return response.ok ? response.json() : null;
                    })
                    .then(function (data) {
                        if (data) {
                            handleProgress(data);
                        }
                    })
                    .catch(function () {});
            }

            function disconnectSocket() {
                if (echo) {
                    try {
                        echo.disconnect();
                    } catch (error) {}
                    echo = null;
                }
            }

            function connectSocket(token) {
                if (typeof Echo === 'undefined' || typeof Pusher === 'undefined' || !pusherKey) {
                    setConnectionBadge(false);
                    return;
                }

                try {
                    echo = new Echo({
                        broadcaster: 'pusher',
                        key: pusherKey,
                        cluster: pusherCluster,
                        wsHost: window.location.hostname,
                        wsPort: pusherPort,
                        wssPort: pusherPort,
                        forceTLS: forceTLS,
                        encrypted: forceTLS,
                        enabledTransports: forceTLS ? ['wss'] : ['ws'],
                        disableStats: true,
                    });

                    echo.connector.pusher.connection.bind('connected', function () {
                        setConnectionBadge(true);
                    });

                    echo.connector.pusher.connection.bind('unavailable', function () {
                        setConnectionBadge(false);
                    });

                    echo.connector.pusher.connection.bind('failed', function () {
                        setConnectionBadge(false);
                    });

                    echo.channel('product-import.' + token).listen('.ProductImportProgress', function (data) {
                        handleProgress(data);
                    });
                } catch (error) {
                    setConnectionBadge(false);
                }
            }

            function finalizeImport() {
                if (finished) {
                    return;
                }

                finished = true;

                if (pollTimer) {
                    clearInterval(pollTimer);
                    pollTimer = null;
                }

                disconnectSocket();
                setLoading(false);

                fetch(currentImport.progressUrl, {
                    headers: { 'Accept': 'application/json' },
                })
                    .then(function (response) {
                        return response.ok ? response.json() : null;
                    })
                    .then(function (data) {
                        if (!data) {
                            showError(messages.failed);
                            return;
                        }

                        if (data.state === 'failed') {
                            showError(data.error_message || messages.failed);
                            return;
                        }

                        renderResult(data);
                    })
                    .catch(function () {
                        showError(messages.failed);
                    });
            }

            function startTracking(data) {
                currentImport = {
                    id: data.import_id,
                    token: data.token,
                    progressUrl: data.progress_url,
                };
                finished = false;

                progressPanel.classList.remove('d-none');
                resultBox.innerHTML = '<div class="text-center text-muted py-3"><i class="fas fa-hourglass-half" style="font-size: 30px;"></i><p class="mt-2 mb-0 small">' + escapeHtml(messages.queuedMessage) + '</p></div>';

                renderProgress({
                    status: 'pending',
                    total: Number(data.total || 0),
                    processed: 0,
                    created: 0,
                    updated: 0,
                    failed: 0,
                    warning_count: 0,
                    percent: 0,
                    finished: false,
                });

                setLoading(true, messages.starting);
                connectSocket(data.token);

                if (pollTimer) {
                    clearInterval(pollTimer);
                }
                pollTimer = setInterval(pollProgress, 2000);
                pollProgress();
            }

            fileInput.addEventListener('change', resetFileState);
            bindDropzone(fileInput, dropzone, fileName);

            startBtn.addEventListener('click', function () {
                const file = fileInput.files[0];

                if (!file) {
                    showError(messages.selectFile);
                    return;
                }

                setLoading(true);
                progressPanel.classList.add('d-none');
                resultBox.innerHTML = '<div class="text-center text-muted py-4"><i class="fas fa-spinner fa-spin" style="font-size: 34px;"></i><p class="mt-2 mb-0">' + escapeHtml(messages.starting) + '</p></div>';

                let started = false;

                readFile(file)
                    .then(function (rows) {
                        if (!rows.length) {
                            throw new Error(messages.noRows);
                        }

                        const normalized = rows.map(normalizeRow);

                        return postJson(startUrl, { rows: normalized, file_name: file.name });
                    })
                    .then(function (result) {
                        if (!result.response.ok) {
                            if (result.response.status === 422 && result.data.errors) {
                                showValidationErrors(resultBox, messages, result.data.errors);
                                return;
                            }

                            throw new Error(result.data.message || messages.failed);
                        }

                        started = true;
                        startTracking(result.data);
                    })
                    .catch(function (error) {
                        showError(error.message || messages.failed);
                    })
                    .finally(function () {
                        if (!started) {
                            setLoading(false);
                        }
                    });
            });
        })();
    })();
</script>
@endsection
