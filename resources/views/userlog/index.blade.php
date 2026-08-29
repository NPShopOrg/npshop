@extends('layouts.admin')
@section('page-title')
    {{__('User Logs')}}
@endsection
@section('title')
       {{__('Users Logs')}}
@endsection
@section('breadcrumb')
        <li class="breadcrumb-item"><a href="{{ route('dashboard') }}">{{__('Home')}}</a></li>
        <li class="breadcrumb-item">{{__('User Logs')}}</li>
@endsection

@section('filter')
@endsection
@section('content')
    <div class="row">
        <div class="col-sm-12">
            <div class="row">
                <div class="card">
                    <div class="cardcard-body">
                        <div class="collapse show" style="margin-left:1000px" id="collapseExample" style="">
                            {{ Form::open(['url' => ['userlog'], 'method' => 'get' , 'id' => 'userlogs_filter']) }}
                            <div class="row filter-css">
                                <div class="col-auto">
                                    {{ Form::month('month', isset($_GET['month']) ? $_GET['month'] : '', ['class' => 'form-control']) }}
                                </div>
                                <div class="col-md-4">
                                    {{-- @dd($userList); --}}
                                    {{ Form::select('user', $usersList, isset($_GET['users']) ? $_GET['users'] : '', ['class' => 'form-control select ', 'id' => 'id']) }}
                                </div>
                                <div class="action-btn bg-primary ms-5" style="margin-top:8px">
                                    <div class="col-auto ">
                                        <button type="submit" class="mx-3 btn btn-sm align-items-center text-white"
                                        onclick="document.getElementById('userlogs_filter').submit(); return false;"
                                            data-bs-toggle="tooltip" title="{{ __('Apply') }}"
                                            data-title="{{ __('Apply') }}"><i class="ti ti-search"></i></button>
                                    </div>
                                </div>
                                {{ Form::close() }}
                                <div class="action-btn bg-danger ms-2" style="margin-top:8px">
                                    <div class="col-auto">
                                        <a href="{{secure_url('userlog')}}" data-bs-toggle="tooltip"
                                            title="{{ __('Reset') }}"data-title="{{ __('Reset') }}"
                                            class="mx-3 btn btn-sm align-items-center text-white"><i
                                                class="ti ti-trash-off"></i></a>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="card">
                    <div class="card-body table-border-style">
                        <div class="table-responsive overflow_hidden">
                            <table id="datatable" class="table align-items-center datatable">
                                <thead class="thead-light">
                                    <tr>
                                        <th>{{__('Name')}}</th>
                                        <th>{{__('Email')}}</th>
                                        <th>{{__('IP')}}</th>
                                        <th>{{__('Last Login At')}}</th>
                                        <th>{{__('Country')}}</th>
                                        <th>{{__('Device Type')}}</th>
                                        <th>{{__('Os Name')}}</th>
                                        <th>{{__('Details')}}</th>
                                    </tr>
                                </thead>
                                @foreach ($users as $user)
                                <tr>
                                @php
                                    $json = json_decode($user->details);
                                @endphp
                                <td>{{ $user->user_name }}</td>
                                <td>{{ $user->user_email }}</td>
                                <td>{{ $user->ip}}</td>
                                <td>{{ $user->date}}</td>
                                <td>{{ $json->country}}</td>
                                <td>{{ $json->device_type}}</td>
                                <td>{{ $json->os_name}}</td>
                                <td>
                                    <div class="action-btn bg-warning ms-2">
                                        <a href="#" data-size="md"
                                            data-url="{{ route('userlog.view', $user->id) }}"
                                            data-bs-toggle="tooltip" title="{{ __('View') }}"
                                            data-ajax-popup="true" data-title="{{ __('View User Logs') }}"
                                            class="mx-3 btn btn-sm d-inline-flex align-items-center text-white">
                                            <i class="ti ti-eye"></i>
                                        </a>
                                    </div>
                                    <div class="action-btn bg-danger ms-2">
                                        {!! Form::open(['method' => 'DELETE', 'route' => ['userlog.destroy', $user->id]]) !!}
                                        <a href="#!" class="mx-3 btn btn-sm align-items-center show_confirm ">
                                            <i class="ti ti-trash text-white" data-bs-toggle="tooltip"
                                                data-bs-original-title="{{ __('Delete') }}"></i>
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
    </div>
@endsection




