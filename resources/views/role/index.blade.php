@extends('layouts.admin')
@section('page-title')
    {{__('Role')}}
@endsection
@section('title')
        {{ __('Role')}}
@endsection
@section('breadcrumb')
    <li class="breadcrumb-item"><a href="{{ route('dashboard') }}">{{__('Home')}}</a></li>
    <li class="breadcrumb-item">{{__('Role')}}</li>
@endsection
@section('action-btn')
    @can('Create Role')

            <a href="#" data-url="{{ route('role.create') }}" data-size="lg" data-ajax-popup="true" data-bs-toggle="tooltip"title="{{__(' Create')}}"data-title="{{__('Create New Role')}}" class="btn btn-sm btn-primary btn-icon m-1">
                <i class="ti ti-plus" data-feather="plus"></i>
            </a>
        </div>
    @endcan
@endsection
@section('filter')
@endsection
@section('content')
<div class="row">
    <div class="col-xl-12">
        <div class="card">
            <div class="table-responsive">
                <div class="table-responsive">
                    <table class="table datatable" id="datatable1">
                        <thead>
                            <tr>
                                <th width="150">{{__('Role')}} </th>
                                <th>{{__('Permissions')}} </th>
                                @if(Gate::check('Edit Role') || Gate::check('Delete Role'))
                                    <th width="150" class="text-end">{{__('Action')}} </th>
                                @endif
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($roles as $role)
                                <tr>
                                    <td width="150">{{ $role->name }}</td>
                                    <td class="Permission mt-10">
                                        <div class="badges">
                                            @for($j=0;$j<count($role->permissions()->pluck('name'));$j++)
                                                <span class="badge bg-primary p-1 px-2 rounded ">{{\App\Models\Utility::traduzirRole($role->permissions()->pluck('name')[$j])}}</span>
                                            @endfor
                                        </div>
                                    </td>
                                    @if(Gate::check('Edit Role') || Gate::check('Delete Role'))
                                        <td class="text-end">
                                            @can('Edit Role')

                                                    <a href="#" class="mx-3 btn btn-sm d-inline-flex align-items-center text-white" data-url="{{ route('role.edit',$role->id) }}" data-size="lg" data-ajax-popup="true" data-bs-toggle="tooltip" title="{{__('Edit')}}" data-title="{{__('Edit Role')}}">
                                                        <i class="ti ti-edit" data-feather="edit"></i>
                                                    </a>
                                                </div>
                                            @endcan

                                            @can('Delete Role')

                                                    {!! Form::open(['method' => 'DELETE', 'route' => ['role.destroy', $role->id]]) !!}
                                                        <a href="#!" class="mx-3 btn btn-sm  align-items-center text-white show_confirm" data-bs-toggle="tooltip" title="{{__('Delete')}}">
                                                            <i class="ti ti-trash" data-feather="trash-2"></i>
                                                        </a>
                                                    {!! Form::close() !!}
                                                </div>
                                            @endcan
                                        </td>
                                    @endif
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>



@endsection
