@extends('layouts.admin')
@section('title')
	Dashboard
@endsection
@section('content')
	<div class="row">
		<div class="col-lg-3 col-md-6">
			<div class="card bg-info">
				<div class="card-body">
					<div class="d-flex no-block">
						<div class="me-3 align-self-center">
							<img src="public/assets/images/icon/income-w.png" alt="Income"/>
						</div>
						<div class="align-self-center">
							<h6 class="text-white mt-2 mb-0">{{ __('Usuários') }}</h6>
							<h2 class="mt-0 text-white">{{$users}}</h2>
						</div>
					</div>
				</div>
			</div>
		</div>
		<div class="col-lg-3 col-md-6">
			<div class="card bg-success">
				<div class="card-body">
					<div class="d-flex no-block">
						<div class="me-3 align-self-center">
							<img src="public/assets/images/icon/expense-w.png" alt="Income"/>
						</div>
						<div class="align-self-center">
							<h6 class="text-white mt-2 mb-0">{{ __('Locatários Cadastrados') }}</h6>
							<h2 class="mt-0 text-white">{{$renters}}</h2>
						</div>
					</div>
				</div>
			</div>
		</div>
		<div class="col-lg-3 col-md-6">
			<div class="card bg-primary">
				<div class="card-body">
					<div class="d-flex no-block">
						<div class="me-3 align-self-center">
							<img src="public/assets/images/icon/assets-w.png" alt="Income"/>
						</div>
						<div class="align-self-center">
							<h6 class="text-white mt-2 mb-0">{{ __('Imóveis Cadastrados') }}</h6>
							<h2 class="mt-0 text-white">{{$immobiles}}</h2>
						</div>
					</div>
				</div>
			</div>
		</div>
		<div class="col-lg-3 col-md-6">
			<div class="card bg-danger">
				<div class="card-body">
					<div class="d-flex no-block">
						<div class="me-3 align-self-center">
							<img src="public/assets/images/icon/staff-w.png" alt="Income"/>
						</div>
						<div class="align-self-center">
							<h6 class="text-white mt-2 mb-0">{{ __('Proprietários Cadastrados') }}</h6>
							<h2 class="mt-0 text-white">{{$owners}}</h2>
						</div>
					</div>
				</div>
			</div>
		</div>
	</div>
	<!-- End row -->
	<!-- Start row -->
	<div class="row">
		<div class="col-lg-12 d-flex align-items-stretch">
			<div class="card w-100">
				<div class="card-body">
					<div class="d-md-flex">
						<div>
							<h3 class="card-title mb-1">
								<span class="lstick d-inline-block align-middle"></span>{{ __('Recebimentos do Mês') }}
							</h3>
						</div>
					</div>
				</div>
				<div class="bg-info stats-bar">
					<div class="row">
						<div class="col-lg-12 col-md-12">
							<div class="p-3 active">
								<h6 class="text-white">{{ __('Total') }}</h6>
								<h3 class="text-white mb-0">{{\App\Models\Utility::priceFormat($thisMonthAmount)}}</h3>
							</div>
						</div>
					</div>
				</div>
				<div class="card-body mt-4">
					<div class="position-relative">
						<div class="table-responsive">
							<table id="scroll_ver_hor" data-order='[[ 1, "asc" ]]' class="table table-striped table-bordered display nowrap" style="width: 100%">
								<thead>
									<tr>
										<th>{{ __('Pedido') }}</th>
										<th>{{ __('Data') }}</th>
										<th>{{ __('Nome') }}</th>
										<th>{{ __('Plano') }}</th>
										<th>{{ __('Preço') }}</th>
										<th>{{ __('Forma de Pagamento') }}</th>
										<th>{{ __('Status') }}</th>
									</tr>
								</thead>
								<tbody>
									@foreach($orders as $order)
										<tr>
											<td>{{$order->order_id}}</td>
											<td>{{$order->created_at->format('d-m-Y')}}</td>
											<td>{{$order->name}}</td>
											<td>{{$order->plan_name}}</td>
											<td>{{\App\Models\Utility::priceFormat($order->price)}}</td>
											<td>{{$order->payment_type}}</td>

											<td>
												@if($order->payment_status == 'succeeded')
													<span class="badge bg-success">{{ __('Processado') }}</span>
												@else
													<span class="badge bg-danger">{{ __('Cancelado') }}</span>
												@endif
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
@push('script')
	<script src="public/dist/libs/moment-js/build/moment.min.js"></script>
	<script src="public/dist/libs/footable-v3/compiled/footable.min.js"></script>
	<script src="public/dist/js/pages/tables/footable-init.js"></script>
@endpush
