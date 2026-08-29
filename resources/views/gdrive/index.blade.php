@extends('layouts.admin')
@section('title')
	Dashboard
@endsection
@section('content')
	<div class="row">
		<div class="container">
			<h1>{{ __('Seus Arquivos no Google Drive') }}</h1>
			<ul>
				@foreach ($files as $file)
					<li>{{ $file->name }}</li>
				@endforeach
			</ul>
		</div>
	</div>
@endsection
@push('script')
	<script src="public/dist/libs/moment-js/build/moment.min.js"></script>
	<script src="public/dist/libs/footable-v3/compiled/footable.min.js"></script>
	<script src="public/dist/js/pages/tables/footable-init.js"></script>
@endpush
