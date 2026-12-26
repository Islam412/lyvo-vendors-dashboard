@extends('layouts.admin')

@section('title', $title)

@section('style')
<style>
    .taxonomy-import-card {
        border: 0;
        border-radius: 14px;
        box-shadow: 0 6px 24px rgba(31, 45, 61, .07);
    }
    .taxonomy-import-heading {
        font-weight: 700;
        letter-spacing: -.01em;
    }
    .taxonomy-import-note {
        background: #f7f9fc;
        border: 1px solid #e6edf5;
        border-radius: 12px;
        padding: 14px 16px;
        color: #51606f;
        font-size: 13px;
        line-height: 1.7;
        text-align: start;
    }
    .taxonomy-import-note ul {
        padding-inline-start: 18px;
        margin: 0;
    }
    .taxonomy-import-note li + li {
        margin-top: 4px;
    }
    .import-dropzone {
        border: 2px dashed #ced4da;
        border-radius: 12px;
        padding: 28px 18px;
        text-align: center;
        background: #fafbfd;
        transition: border-color .18s ease, background .18s ease;
    }
    .import-dropzone.is-dragover {
        border-color: #3b82f6;
        background: #eef4ff;
    }
    .import-dropzone i {
        font-size: 38px;
        color: #8a939c;
        margin-bottom: 10px;
    }
    .import-dropzone p {
        text-align: center;
    }
    .import-stat {
        border-radius: 10px;
        padding: 12px 14px;
        color: #fff;
        text-align: center;
    }
    .import-stat h3 {
        margin: 0;
        font-size: 22px;
        font-weight: 800;
    }
    .import-stat small {
        opacity: .92;
        font-size: 12px;
    }
    .import-stat-total { background: #6c757d; }
    .import-stat-created { background: #28a745; }
    .import-stat-updated { background: #17a2b8; }
    .import-stat-failed { background: #dc3545; }
    .import-errors-table th,
    .import-errors-table td {
        font-size: 13px;
        vertical-align: middle;
        text-align: start;
    }
    .taxonomy-import-result {
        border: 1px solid #e6edf5;
        border-radius: 12px;
        min-height: 150px;
    }
    html[dir="rtl"] .taxonomy-import-card .card-header,
    html[dir="rtl"] .taxonomy-import-card .card-body {
        text-align: right;
    }
</style>
@endsection

@section('content')
    <div class="content-header">
        <div class="row mb-2">
            <div class="col-sm-6">
                <h1 class="m-0 taxonomy-import-heading">{{ $heading }}</h1>
            </div>
            <div class="col-sm-6">
                <ol class="breadcrumb float-sm-right">
                    <li class="breadcrumb-item"><a href="{{ route('dashboard.home') }}">{{ trans('admin.Home') }}</a></li>
                    <li class="breadcrumb-item"><a href="{{ $indexUrl }}">{{ $indexLabel }}</a></li>
                    <li class="breadcrumb-item active">{{ trans('admin.Import') }}</li>
                </ol>
            </div>
        </div>
    </div>

    <section class="content">
        <div class="row">
            <div class="col-lg-8 mb-4">
                <div class="card taxonomy-import-card">
                    <div class="card-header bg-white border-bottom-0 pb-0 pt-3">
                        <h3 class="card-title taxonomy-import-heading mb-2">
                            <i class="fas fa-file-import text-primary"></i> {{ $heading }}
                        </h3>
                    </div>

                    <div class="card-body">
                        <div class="taxonomy-import-note mb-4">
                            <ul>
                                <li>{{ $notes }}</li>
                                <li>{{ trans('admin.Taxonomy import matching note') }}</li>
                                <li>{{ trans('admin.Maximum 5000 rows per import.') }}</li>
                            </ul>
                        </div>

                        <div class="form-group mb-3">
                            <label class="mb-2">{{ $fileLabel }}</label>
                            <div class="import-dropzone" id="taxonomy-dropzone">
                                <i class="fas fa-cloud-upload-alt"></i>
                                <p class="mb-2">{{ trans('admin.Drag and drop the file here or click to select') }}</p>
                                <label class="btn btn-outline-primary btn-sm mb-0" for="taxonomy-file">
                                    <i class="fas fa-folder-open"></i> {{ trans('admin.Choose file') }}
                                </label>
                                <input type="file" id="taxonomy-file" class="d-none" accept=".csv,.xlsx,.xls">
                                <p class="mt-2 mb-0 text-muted" id="taxonomy-file-name">{{ trans('admin.No file selected') }}</p>
                            </div>
                        </div>

                        <div class="d-flex flex-wrap align-items-center">
                            <button type="button" id="taxonomy-import-btn" class="btn btn-primary mr-2 mb-2">
                                <i class="fas fa-file-import"></i> {{ $buttonLabel }}
                            </button>
                            <a href="{{ $indexUrl }}" class="btn btn-default mb-2">
                                {{ trans('admin.Cancel') }}
                            </a>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-lg-4 mb-4">
                <div class="card taxonomy-import-card h-100">
                    <div class="card-header bg-white border-bottom-0 pb-0 pt-3">
                        <h3 class="card-title taxonomy-import-heading mb-2">{{ trans('admin.Import result') }}</h3>
                    </div>
                    <div class="card-body">
                        <div id="taxonomy-result" class="taxonomy-import-result p-3">
                            <div class="text-center text-muted py-4">
                                <i class="fas fa-chart-simple" style="font-size: 36px;"></i>
                                <p class="mt-2 mb-0 small">{{ trans('admin.No import has been run yet') }}</p>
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
<script type="text/javascript">
    (function () {
        const fileInput = document.getElementById('taxonomy-file');
        const dropzone = document.getElementById('taxonomy-dropzone');
        const fileName = document.getElementById('taxonomy-file-name');
        const importBtn = document.getElementById('taxonomy-import-btn');
        const resultBox = document.getElementById('taxonomy-result');

        if (!fileInput || !dropzone || !importBtn || !resultBox) {
            return;
        }

        const csrfToken = @json(csrf_token());
        const importUrl = @json($importUrl);
        const buttonLabel = @json($buttonLabel);

        const messages = {
            noRows: @json(trans('admin.The file contains no rows')),
            unreadable: @json(trans('admin.Unable to read the file')),
            selectFile: @json(trans('admin.Please select a file to import')),
            failed: @json(trans('admin.Import failed')),
            importing: @json(trans('admin.Importing...')),
            total: @json(trans('admin.Total rows')),
            created: @json(trans('admin.Created')),
            updated: @json(trans('admin.Updated')),
            failedCount: @json(trans('admin.Failed')),
            row: @json(trans('admin.Row')),
            name: @json(trans('admin.Name')),
            message: @json(trans('admin.Message')),
            errorsTitle: @json(trans('admin.Taxonomy import errors title')),
            ready: @json(trans('admin.Taxonomy import ready')),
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

        function updateFileName() {
            fileName.textContent = fileInput.files.length ? fileInput.files[0].name : messages.noFile;
        }

        function setLoading(loading) {
            importBtn.disabled = loading;
            importBtn.innerHTML = loading
                ? '<i class="fas fa-spinner fa-spin"></i> ' + escapeHtml(messages.importing)
                : '<i class="fas fa-file-import"></i> ' + escapeHtml(buttonLabel);
        }

        function statBox(className, value, label) {
            return '<div class="col-6 mb-2">' +
                '<div class="import-stat ' + className + '">' +
                '<h3>' + escapeHtml(value) + '</h3>' +
                '<small>' + escapeHtml(label) + '</small>' +
                '</div></div>';
        }

        function showValidationErrors(errors) {
            let html = '<div class="alert alert-danger mb-0"><strong>' + escapeHtml(messages.failed) + '</strong><ul class="mb-0 pl-3 mt-1">';

            Object.keys(errors || {}).forEach(function (key) {
                (errors[key] || []).forEach(function (message) {
                    html += '<li>' + escapeHtml(message) + '</li>';
                });
            });

            html += '</ul></div>';
            resultBox.innerHTML = html;
        }

        function readFile(file) {
            return new Promise(function (resolve, reject) {
                const reader = new FileReader();

                reader.onload = function (event) {
                    try {
                        if (typeof XLSX === 'undefined') {
                            throw new Error(messages.unreadable);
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
                        reject(new Error(messages.unreadable));
                    }
                };

                reader.onerror = function () {
                    reject(new Error(messages.unreadable));
                };

                reader.readAsArrayBuffer(file);
            });
        }

        function postJson(payload) {
            return fetch(importUrl, {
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

        function renderResult(data) {
            let html = '<div class="row">';
            html += statBox('import-stat-total', data.total, messages.total);
            html += statBox('import-stat-created', data.created, messages.created);
            html += statBox('import-stat-updated', data.updated, messages.updated);
            html += statBox('import-stat-failed', data.failed, messages.failedCount);
            html += '</div>';

            if (data.errors && data.errors.length) {
                html += '<div class="mb-2 font-weight-bold text-danger">' + escapeHtml(messages.errorsTitle) + '</div>';
                html += '<div class="table-responsive">';
                html += '<table class="table table-sm table-bordered import-errors-table mb-0">';
                html += '<thead><tr><th style="width:56px">' + escapeHtml(messages.row) + '</th><th>' + escapeHtml(messages.name) + '</th><th>' + escapeHtml(messages.message) + '</th></tr></thead><tbody>';
                data.errors.forEach(function (error) {
                    html += '<tr>' +
                        '<td>' + escapeHtml(error.row) + '</td>' +
                        '<td>' + escapeHtml(error.name || '-') + '</td>' +
                        '<td class="text-danger">' + escapeHtml(error.message) + '</td>' +
                        '</tr>';
                });
                html += '</tbody></table></div>';
            } else {
                html += '<div class="alert alert-success mt-2 mb-0"><i class="fas fa-circle-check"></i> ' + escapeHtml(messages.ready) + '</div>';
            }

            resultBox.innerHTML = html;
        }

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
                fileInput.files = files;
                updateFileName();
                resultBox.innerHTML = '<div class="text-center text-muted py-4"><i class="fas fa-chart-simple" style="font-size: 36px;"></i><p class="mt-2 mb-0 small">' + escapeHtml(@json(trans('admin.No import has been run yet'))) + '</p></div>';
            }
        });

        fileInput.addEventListener('change', function () {
            updateFileName();
            resultBox.innerHTML = '<div class="text-center text-muted py-4"><i class="fas fa-chart-simple" style="font-size: 36px;"></i><p class="mt-2 mb-0 small">' + escapeHtml(@json(trans('admin.No import has been run yet'))) + '</p></div>';
        });

        importBtn.addEventListener('click', function () {
            const file = fileInput.files[0];

            if (!file) {
                resultBox.innerHTML = '<div class="alert alert-danger mb-0">' + escapeHtml(messages.selectFile) + '</div>';
                return;
            }

            setLoading(true);
            resultBox.innerHTML = '<div class="text-center text-muted py-4"><i class="fas fa-spinner fa-spin" style="font-size: 30px;"></i><p class="mt-2 mb-0 small">' + escapeHtml(messages.importing) + '</p></div>';

            readFile(file)
                .then(function (rows) {
                    if (!rows.length) {
                        throw new Error(messages.noRows);
                    }

                    return postJson({ rows: rows });
                })
                .then(function (result) {
                    if (result.response.status === 422) {
                        if (result.data && result.data.errors) {
                            showValidationErrors(result.data.errors);
                        } else {
                            throw new Error((result.data && result.data.message) || messages.failed);
                        }
                        return;
                    }

                    if (!result.response.ok) {
                        throw new Error((result.data && result.data.message) || messages.failed);
                    }

                    renderResult(result.data);
                })
                .catch(function (error) {
                    resultBox.innerHTML = '<div class="alert alert-danger mb-0">' + escapeHtml(error.message || messages.failed) + '</div>';
                })
                .finally(function () {
                    setLoading(false);
                });
        });
    })();
</script>
@endsection
