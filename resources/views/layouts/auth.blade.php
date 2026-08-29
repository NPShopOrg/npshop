@php
	$logo = url('assets/logo.png');
@endphp
		<!DOCTYPE html>
<html lang="pt" dir="">

	<meta name="csrf-token" content="{{ csrf_token() }}">

	<head>
    @include('partials.analytics.gtag')
		<meta charset="utf-8"/>
		<meta http-equiv="X-UA-Compatible" content="IE=edge"/>
		<meta name="viewport" content="width=device-width, initial-scale=1"/>
		<meta name="keywords" content="npshop nintendo switch saves"/>
		<meta name="description" content="NPShop é a ferramenta que o seu switch precisa!"/>
		<meta name="robots" content="noindex,nofollow"/>
		<title>NPShop</title>
		<link rel="canonical" href="{{ url('/') }}"/>
		<!-- Favicon icon -->
		<link rel="icon" type="image/png" sizes="16x16" href="{{$logo}}"/>
		<!-- this page js -->


        <link rel="stylesheet" href="{{secure_url('dist/libs/jvectormap/jquery-jvectormap.css')}}">
        <link rel="stylesheet" href="{{secure_url('dist/libs/datatables.net-bs5/css/dataTables.bootstrap5.min.css')}}">
        <link rel="stylesheet" href="{{secure_url('dist/libs/prismjs/themes/prism-okaidia.min.css')}}">
        <link rel="stylesheet" href="{{secure_url('dist/libs/dropzone/dist/min/dropzone.min.css')}}">
        <link href="{{secure_url('dist/css/style.min.css')}}" rel="stylesheet"/>
        <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.css">
        <script src="https://oss.maxcdn.com/libs/html5shiv/3.7.0/html5shiv.js"></script>
        <script src="https://oss.maxcdn.com/libs/respond.js/1.4.2/respond.min.js"></script>
        <script src="https://oss.maxcdn.com/libs/html5shiv/3.7.0/html5shiv.js"></script>
        <script src="https://oss.maxcdn.com/libs/respond.js/1.4.2/respond.min.js"></script>
        <style>
            :root {
                --nps-preloader-bg: #f6f8fc;
                --nps-preloader-icon: #2962ff;
            }

            @media (prefers-color-scheme: dark) {
                :root {
                    --nps-preloader-bg: #0e1622;
                    --nps-preloader-icon: #7aa2ff;
                }
            }

            .preloader {
                background: var(--nps-preloader-bg) !important;
            }

            .preloader svg {
                color: var(--nps-preloader-icon);
            }

            .preloader .nps-gamepad-body {
                fill: currentColor;
                fill-opacity: .14;
                stroke: currentColor;
            }

            .preloader .nps-gamepad-detail {
                stroke: currentColor;
                fill: none;
            }

            .preloader .nps-gamepad-button {
                fill: currentColor;
            }
        </style>
	</head>

	<body>
		<div class="preloader">
			<svg class="tea lds-ripple" width="52" height="52" viewBox="0 0 64 64" fill="none" xmlns="http://www.w3.org/2000/svg">
				<path class="nps-gamepad-body" d="M20 22H44C52.4 22 58.8 29.4 57.9 37.7L56.7 48.1C56 54.4 48.6 57.4 43.7 53.4L36.5 47.5H27.5L20.3 53.4C15.4 57.4 8 54.4 7.3 48.1L6.1 37.7C5.2 29.4 11.6 22 20 22Z" stroke-width="2.8"></path>
				<path class="nps-gamepad-detail" d="M20 36H30" stroke-width="2.8" stroke-linecap="round"></path>
				<path class="nps-gamepad-detail" d="M25 31V41" stroke-width="2.8" stroke-linecap="round"></path>
				<circle class="nps-gamepad-button" cx="43.5" cy="34" r="2.7"></circle>
				<circle class="nps-gamepad-button" cx="49" cy="39.5" r="2.7"></circle>
				<circle class="nps-gamepad-button" cx="39.5" cy="39.5" r="2.7"></circle>
				<circle class="nps-gamepad-button" cx="45" cy="45" r="2.7"></circle>
			</svg>
		</div>
		<div id="main-wrapper">
			<!-- -------------------------------------------------------------- -->
			<!-- Login box.scss -->
			<!-- -------------------------------------------------------------- -->
			<div class="row auth-wrapper gx-0">
				<div class="col-lg-3 bg-dark auth-box-2 on-sidebar">
					<div class="h-100 d-flex align-items-center justify-content-center">
						<div class="row justify-content-center text-center">
							<div class="col-md-7 col-lg-12 col-xl-9">
								<div>
							<span class="db">
								<img src="{{$logo}}" alt="NPShop" width="96"/>
							</span> <span class="db">
								<h3 class="text-white md-0">NPShop</h3>
							</span>
								</div>
								<h2 class="text-white mt-4 fw-light">
									{{ __('Não perca') }}
									<span class="font-weight-medium">{{ __('O Que É Seu') }}</span> {{ __('Com Uma Solução Completa') }}
								</h2>
								<p class="op-5 text-white fs-4 mt-4">
									{{ __('Administre seus backups e saves de qualquer lugar, 24x7.') }}<br>{{ __('Todo o poder na palma da sua mão.') }}
								</p>
							</div>
						</div>
					</div>
				</div>
				<div class="col-lg-9 d-flex align-items-center justify-content-center position-relative">
					<div class="row justify-content-center w-100 mt-4 mt-lg-0">
						<div class="col-lg-4 col-md-6">
							@yield('content')
						</div>
					</div>
				</div>
			</div>
		</div>
        <!-- Vendor libs -->
        <script src="{{ url('dist/libs/jquery/dist/jquery.min.js') }}"></script>
        <script src="{{ url('dist/libs/bootstrap/dist/js/bootstrap.bundle.min.js') }}"></script>
        <script src="{{ url('dist/js/app.min.js') }}"></script>
        <script src="{{ url('dist/js/app.init.js') }}"></script>
        <script src="{{ url('dist/js/app-style-switcher.js') }}"></script>
        <script src="{{ url('dist/libs/perfect-scrollbar/dist/js/perfect-scrollbar.jquery.js') }}"></script>
        <script src="{{ url('dist/libs/jquery-sparkline/jquery.sparkline.min.js') }}"></script>
        <script src="{{ url('dist/js/waves.js') }}"></script>
        <script src="{{ url('dist/js/sidebarmenu.js') }}"></script>
        <script src="{{ url('dist/js/feather.min.js') }}"></script>
        <script src="{{ url('dist/js/custom.min.js') }}"></script>
        <script src="{{ url('dist/js/plugins/sweetalert2.all.min.js') }}"></script>
        <script src="{{ url('dist/libs/jvectormap/jquery-jvectormap.min.js') }}"></script>
        <script src="{{ url('assets/extra-libs/jvectormap/jquery-jvectormap-us-aea-en.js') }}"></script>
        <script src="{{ url('dist/js/pages/dashboards/dashboard3.js') }}"></script>
        <script src="https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.js"></script>
        <script src="{{ url('dist/js/plugins/toastr-init.js') }}"></script>
        <script src="{{ url('dist/libs/datatables.net/js/jquery.dataTables.min.js') }}"></script>
        <script src="{{ url('dist/js/pages/datatable/datatable-basic.init.js') }}"></script>
        <script src="{{ url('dist/libs/prismjs/prism.js') }}"></script>
        <script src="{{ url('dist/js/pages/widget/card-custom.js') }}"></script>
        <script src="{{ url('dist/js/modals.js') }}"></script>
        <script src="{{ url('dist/libs/dropzone/dist/min/dropzone.min.js') }}"></script>
        <script src="{{ url('dist/libs/inputmask/dist/jquery.inputmask.min.js') }}"></script>
        <script src="{{ url('dist/js/pages/forms/mask/mask.init.js') }}"></script>
        @yield('script')

        @if(Session::has('success'))
            <script> $(function () {
                    toastr.success("{{ Session::get('success') }}");
                }) </script>
        @endif
        @if(Session::has('error'))
            <script> $(function () {
                    toastr.error("{{ Session::get('error') }}");
                }) </script>
        @endif
	</body>
</html>
