@extends('layouts.admin')

@section('title', trans('admin.Collections'))

@section('content')
    <div class="content-header">
        <div class="row mb-2">
            <div class="col-sm-6">
                <h1 class="m-0">{{ trans('admin.Collections') }}</h1>
            </div>
            <div class="col-sm-6">
                <ol class="breadcrumb float-sm-right">
                    <li class="breadcrumb-item"><a href="{{ route('dashboard.home') }}">{{ trans('admin.Home') }}</a></li>
                    <li class="breadcrumb-item active">{{ trans('admin.Collections') }}</li>
                </ol>
            </div>
        </div>
    </div>

    <section class="content">
        <div class="card">
            <div class="card-header">
                @if (auth('user')->user()->has_permission('create-collections'))
                    <a href="{{ route('dashboard.collections.create') }}" class="btn btn-info">{{ trans('admin.Add') }}</a>
                    <a href="{{ route('dashboard.collections.import') }}" class="btn btn-primary">
                        <i class="fas fa-file-import"></i> {{ trans('admin.Import Collections') }}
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
                            <th>{{ trans('admin.Products') }}</th>
                            <th>{{ trans('admin.Created at') }}</th>
                            <th>{{ trans('admin.Actions') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($collections as $collection)
                            <tr>
                                <td>{{ $collection->id }}</td>
                                <td>{{ $collection->translate(LaravelLocalization::getCurrentLocale())->name ?? $collection->name }}</td>
                                <td>{{ $collection->getPath() }}</td>
                                <td>{!! $collection->statusBadge() !!}</td>
                                <td dir="ltr">{{ $collection->external_id ?: '-' }}</td>
                                <td dir="ltr">{{ $collection->external_nuid ?: '-' }}</td>
                                <td>{{ $collection->products_count }}</td>
                                <td>{{ $collection->created_at }}</td>
                                <td>
                                    <div class="dropdown">
                                        <button type="button" class="btn btn-icon" data-toggle="dropdown" aria-label="{{ trans('admin.Actions') }}">
                                            <i class="fas fa-ellipsis-vertical"></i>
                                        </button>
                                        <div class="dropdown-menu dropdown-menu-right" role="menu">
                                            @if (auth('user')->user()->has_permission('update-collections'))
                                                <a class="dropdown-item" href="{{ route('dashboard.collections.edit', $collection->id) }}"><i class="fas fa-pen"></i> {{ trans('admin.Edit') }}</a>
                                            @endif

                                            @if (auth('user')->user()->has_permission('delete-collections'))
                                                <div class="dropdown-divider"></div>
                                                <a class="dropdown-item dropdown-item-danger delete-popup" href="#" data-toggle="modal" data-target="#modal-default" data-url="{{ route('dashboard.collections.destroy', $collection->id) }}"><i class="fas fa-trash"></i> {{ trans('admin.Delete') }}</a>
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
