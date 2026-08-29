@if(Route::is('chat.*') || Route::is('site.print') )
	@yield('content')
@else
	<div class="container-fluid">
		<div class="row page-titles">
			<div class="col-md-12 col-12 align-self-center d-none d-md-flex justify-content-end">
				<ol class="breadcrumb mb-0 p-0 bg-transparent">
					<li class="breadcrumb-item">
						<a href="{{route('home')}}">Home</a>
					</li>
					<li class="breadcrumb-item active">@yield('breadcrumb')</li>
					@yield('breadcrumbextra')
				</ol>
			</div>
			<div class="col-md-12 col-12 align-self-center">
				<h3 class="text-themecolor mb-0">@yield('title')</h3>
			</div>
		</div>
		@yield('content')
	</div>
@endif
