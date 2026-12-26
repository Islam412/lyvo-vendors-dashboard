@extends('layouts.admin')

@section('title', trans('admin.Parent Collections'))

@section('content')
    <div class="content-header">
        <div class="row mb-2">
            <div class="col-sm-6">
                <h1 class="m-0">{{ trans('admin.Parent Collections') }}</h1>
            </div>
            <div class="col-sm-6">
                <ol class="breadcrumb float-sm-right">
                    <li class="breadcrumb-item"><a href="{{ route('dashboard.home') }}">{{ trans('admin.Home') }}</a></li>
                    <li class="breadcrumb-item active">{{ trans('admin.Parent Collections') }}</li>
                </ol>
            </div>
        </div>
    </div>

    <section class="content">
        <div class="card">
            <div class="card-header">
                @if (auth('user')->user()->has_permission('create-parent-collections'))
                    <a href="{{ route('dashboard.parent-collections.create') }}" class="btn btn-info">{{ trans('admin.Add') }}</a>
                    <a href="{{ route('dashboard.parent-collections.import') }}" class="btn btn-primary">
                        <i class="fas fa-file-import"></i> {{ trans('admin.Import Parent Collections') }}
                    </a>
                @else
                    <a href="#" class="btn btn-info disabled">{{ trans('admin.Add') }}</a>
                @endif
            </div>
            <div class="card-body">
                <table id="example1" class="table table-bordered table-striped responsive">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>{{ trans('admin.Name') }}</th>
                            <th>{{ trans('admin.Path') }}</th>
                            <th>{{ trans('admin.Status') }}</th>
                            <th>{{ trans('admin.External ID') }}</th>
                            <th>{{ trans('admin.External NUID') }}</th>
                            <th>{{ trans('admin.Collections') }}</th>
                            <th>{{ trans('admin.Created at') }}</th>
                            <th>{{ trans('admin.Actions') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($parentCollections as $parentCollection)
                            <tr>
                                <td>{{ $parentCollection->id }}</td>
                                <td>{{ $parentCollection->translate(LaravelLocalization::getCurrentLocale())->name ?? $parentCollection->name }}</td>
                                <td>{{ $parentCollection->getPath() }}</td>
                                <td>{!! $parentCollection->statusBadge() !!}</td>
                                <td dir="ltr">{{ $parentCollection->external_id ?: '-' }}</td>
                                <td dir="ltr">{{ $parentCollection->external_nuid ?: '-' }}</td>
                                <td>{{ $parentCollection->collections_count }}</td>
                                <td>{{ $parentCollection->created_at }}</td>
                                <td>
                                    <div class="dropdown">
                                        <button type="button" class="btn btn-icon" data-toggle="dropdown" aria-label="{{ trans('admin.Actions') }}">
                                            <i class="fas fa-ellipsis-vertical"></i>
                                        </button>
                                        <div class="dropdown-menu dropdown-menu-right" role="menu">
                                            @if (auth('user')->user()->has_permission('update-parent-collections'))
                                                <a class="dropdown-item" href="{{ route('dashboard.parent-collections.edit', $parentCollection->id) }}"><i class="fas fa-pen"></i> {{ trans('admin.Edit') }}</a>
                                            @endif

                                            @if (auth('user')->user()->has_permission('delete-parent-collections'))
                                                <div class="dropdown-divider"></div>
                                                <a class="dropdown-item dropdown-item-danger delete-popup" href="#" data-toggle="modal" data-target="#modal-default" data-url="{{ route('dashboard.parent-collections.destroy', $parentCollection->id) }}"><i class="fas fa-trash"></i> {{ trans('admin.Delete') }}</a>
                                            @endif
                                        </div>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </section>
@endsection
