@extends('layouts.admin')
@section('page-title')
    {{__('Permission')}}
@endsection
@section('title')
    {{__('Permission')}}
        
 
@endsection
@section('breadcrumb')
<li class="breadcrumb-item"><a href="{{ route('dashboard') }}">{{__('Home')}}</a></li>
    <li class="breadcrumb-item active" aria-current="page">{{__('Permission')}}</li>
@endsection
@section('action-btn')

    <a href="#" data-size="md" data-url="{{ route('permission.create') }}" data-ajax-popup="true"data-bs-toggle="tooltip" data-title="{{__('Create New Permission')}}" title="{{__('Create')}}"class="btn btn-sm btn-primary btn-icon m-1">
        <i class="ti ti-plus" data-feather="plus"></i>
    </a>
</div>
    
@endsection
@section('filter')
@endsection
@section('content')
<div class="row">
    <div class="col-xl-12">
        <div class="card">
        <div class="table-responsive">
                <div class="table-responsive">
                    <table class="table datatable" id="datatable">
                        <thead>
                            <tr>
                                <th scope="col" class="sort" data-sort="name">{{__('Permission')}}</th>
                                <th class="text-end">{{__('Action')}}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($permissions as $permission)
                            <tr>
                                <td class="sorting_1">{{$permission->name}}</td>
                                <td class="action text-end">

                                        <a href="#" data-size="md" data-url="{{ route('permission.edit',$permission->id) }}" data-bs-toggle="tooltip" title="{{__('Edit')}}"data-ajax-popup="true" data-title="{{__('Edit Permission')}}" class="mx-3 btn btn-sm d-inline-flex align-items-center text-white">
                                            <i class="ti ti-edit" data-feather="edit"></i>
                                        </a>
                                    </div>

                                        {!! Form::open(['method' => 'DELETE', 'route' => ['permission.destroy', $permission->id]]) !!}
                                    <a href="#!" class="mx-3 btn btn-sm   align-items-center text-white show_confirm" data-bs-toggle="tooltip" title="{{__('Delete')}}">
                                        <i class="ti ti-trash" data-feather="trash-2"></i>
                                    </a>
                                    {!! Form::close() !!}
                                </div>
                                
                                    
                                </td>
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
