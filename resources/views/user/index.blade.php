@extends('layouts.admin')
@section('title')
	{{ __('Usuários do Sistema') }}
@endsection
@section('content')
	<div class="row">
		<div class="col-xl-12">
			<div class="card">
				<div class="card-header text-end">
					@can('Create User')
						<a href="#" data-url="{{ route('user.create') }}" data-size="sm" data-ajax-popup="true" data-bs-toggle="tooltip" title="{{ __('Criar novo contrato') }}" data-title="Criar novo contrato" class="btn btn-outline-info text-info text-decoration-none btn-sm">
							<i class="ti ti-plus" data-feather="plus"></i> </a>
					@endcan
				</div>
				<div class="card-body mt-4">
					<div class="position-relative">
						<div class="table-responsive">
							<table data-order='[[ 1, "asc" ]]' id="scroll_ver_hor" class="table table-striped table-bordered display nowrap" style="width: 100%">
								<thead>
									<tr>
										<th>{{ __('Avatar') }}</th>
										<th>{{ __('Nome') }}</th>
										<th>{{ __('Usuário') }}</th>
										<th>{{ __('Email') }}</th>
										<th>{{ __('Tipo') }}</th>
										<th>{{ __('Status') }}</th>
										<th>{{ __('Editar') }}</th>
										<th>{{ __('Excluir') }}</th>
									</tr>
								</thead>
								<tbody>
									@foreach($users as $user)
										<tr>
											<td>
												@php
													$profile=\App\Models\Utility::get_file('upload/profile/');
												@endphp
												<span class="avatar">
                                                    <a href="{{ $profile}}{{ !empty($user->avatar)?$user->avatar:'avatar.png' }}" target="_blank">
                                                        <img class="rounded-circle" width="25%" @if($user->avatar) src="{{$profile}}{{ !empty($user->avatar)?$user->avatar:'avatar.png' }}" @else src="{{ $profile.'avatar.png' }}" @endif  alt="{{ $user->name }}">
                                                    </a>
                                                </span>
											</td>
											<td>
												{{$user->name}}
											</td>
											<td>
												{{$user->username}}
											</td>
											<td>
												{{$user->email}}
											</td>
											@switch($user->type)
												@case('Owner')
													<td><span class="badge bg-success">{{ __('Administrador') }}</span></td>
													@break
												@case('Cliente')
													<td><span class="badge bg-cyan">{{ __('Cliente') }}</span></td>
													@break
												@case('Gerente')
													<td><span class="badge bg-primary">{{ __('Gerente') }}</span></td>
													@break
												@case('staff')
													<td><span class="badge bg-warning">{{ __('Staff') }}</span></td>
													@break
												@default
													<td><span class="badge bg-warning">{{ __('Outros') }}</span></td>
											@endswitch
											@switch($user->type)
												@case(0)
													<td><span class="badge bg-success">{{ __('Ativo') }}</span></td>
													@break
												@case(1)
													<td><span class="badge bg-danger">{{ __('Inativo') }}</span></td>
													@break
												@default
													<td><span class="badge bg-success">{{ __('Ativo') }}</span></td>
											@endswitch
											<td class="text-center">
												@can('Edit User')
													<a href="#" data-ajax-popup="true" data-url="{{ route('user.edit',$user->id) }}" class="text-info edit"><i data-feather="edit" class="feather-sm fill-white"></i></a>
												@endcan
											</td>
											<td class="text-center">
												@can('Delete User')
													{!! Form::open(['method' => 'DELETE', 'route' => ['user.destroy', $user->id]]) !!}
													<a href="#" data-size="md" data-bs-toggle="tooltip" title="{{ __('Excluir') }}" class="text-dark delete ms-2 show_confirm"><i data-feather="trash-2" class="feather-sm fill-white"></i></a>
													{!! Form::close() !!}
												@endcan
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




