@extends('layouts.admin')

@section('title', trans('admin.Categories'))

@section('content')
    <div class="content-header">
        <div class="row mb-2">
            <div class="col-sm-6">
                <h1 class="m-0">{{ trans('admin.Categories') }}</h1>
            </div>
            <div class="col-sm-6">
                <ol class="breadcrumb float-sm-right">
                    <li class="breadcrumb-item"><a href="{{ route('dashboard.home') }}">{{ trans('admin.Home') }}</a></li>
                    <li class="breadcrumb-item active">{{ trans('admin.Categories') }}</li>
                </ol>
            </div>
        </div>
    </div>

    <section class="content">
        <div class="card">
            <div class="card-header">
                @if (auth('user')->user()->has_permission('create-categories'))
                    <a href="{{ route('dashboard.categories.create') }}" class="btn btn-info">{{ trans('admin.Add') }}</a>
                    <a href="{{ route('dashboard.categories.import') }}" class="btn btn-primary">
                        <i class="fas fa-file-import"></i> {{ trans('admin.Import Categories') }}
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
                            <th>{{ trans('admin.Status') }}</th>
                            <th>{{ trans('admin.External ID') }}</th>
                            <th>{{ trans('admin.External NUID') }}</th>
                            <th>{{ trans('admin.Parent Collections') }}</th>
                            <th>{{ trans('admin.Created at') }}</th>
                            <th>{{ trans('admin.Actions') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($categories as $category)
                            <tr>
                                <td>{{ $category->id }}</td>
                                <td>{{ $category->translate(LaravelLocalization::getCurrentLocale())->name ?? $category->name }}</td>
                                <td>{!! $category->statusBadge() !!}</td>
                                <td dir="ltr">{{ $category->external_id ?: '-' }}</td>
                                <td dir="ltr">{{ $category->external_nuid ?: '-' }}</td>
                                <td>{{ $category->parent_collections_count }}</td>
                                <td>{{ $category->created_at }}</td>
                                <td>
                                    <div class="dropdown">
                                        <button type="button" class="btn btn-icon" data-toggle="dropdown" aria-label="{{ trans('admin.Actions') }}">
                                            <i class="fas fa-ellipsis-vertical"></i>
                                        </button>
                                        <div class="dropdown-menu dropdown-menu-right" role="menu">
                                            @if (auth('user')->user()->has_permission('update-categories'))
                                                <a class="dropdown-item" href="{{ route('dashboard.categories.edit', $category->id) }}"><i class="fas fa-pen"></i> {{ trans('admin.Edit') }}</a>
                                            @endif

                                            @if (auth('user')->user()->has_permission('delete-categories'))
                                                <div class="dropdown-divider"></div>
                                                <a class="dropdown-item dropdown-item-danger delete-popup" href="#" data-toggle="modal" data-target="#modal-default" data-url="{{ route('dashboard.categories.destroy', $category->id) }}"><i class="fas fa-trash"></i> {{ trans('admin.Delete') }}</a>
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
