@foreach($plans as $plan)
    <div class="list-group-item">
        <div class="row align-items-center">
            <div class="col ml-n2">
                <a href="#!" class="d-block h6 mb-0">{{$plan->name}}</a>
                <div>
                    <span
                        class="text-sm">{{\Auth::user()->priceFormat($plan->price)}} {{' / '. __(\App\Models\Plan::$arrDuration[$plan->duration])}}</span>
                </div>
            </div>
            <div class="col ml-n2">
                <a href="#!" class="d-block h6 mb-0">{{__('User')}}</a>
                <div>
                    <span class="text-sm">{{$plan->max_user}}</span>
                </div>
            </div>
            <div class="col ml-n2">
                <a href="#!" class="d-block h6 mb-0">{{__('Account')}}</a>
                <div>
                    <span class="text-sm">{{$plan->max_account}}</span>
                </div>
            </div>
            <div class="col ml-n2">
                <a href="#!" class="d-block h6 mb-0">{{__('Contact')}}</a>
                <div>
                    <span class="text-sm">{{$plan->max_contact}}</span>
                </div>
            </div>
            <div class="col-auto">
                @if($user->plan==$plan->id)
                    <span class="badge bg-success p-2 px-3 rounded">{{__('Ativo')}}</span>
                @else

                        <a href="{{route('plan.active',[$user->id,$plan->id])}}"
                           class="btn btn-sm btn-primary btn-icon m-1" data-bs-toggle="tooltip" title="{{__('Upgrade de Plano')}}"
                           data-title="Clique para fazer um upgrade no plano">
                            <span class="btn-inner--icon"><i class="fas fa-cart-plus"></i></span>
                        </a>
                    </div>

                @endif
            </div>
        </div>
    </div>
@endforeach
