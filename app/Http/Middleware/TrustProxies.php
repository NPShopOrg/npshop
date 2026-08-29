<?php

namespace App\Http\Middleware;

use Illuminate\Http\Middleware\TrustProxies as Middleware;
use Illuminate\Http\Request;

class TrustProxies extends Middleware
{
    /**
     * The trusted proxies for this application.
     *
     * Só o loopback. A cadeia real é:
     *   cliente -> Cloudflare -> nginx:443 -> proxy_pass 127.0.0.1:8080 -> PHP-FPM
     *
     * O nginx já resolve o IP verdadeiro no bloco http (`set_real_ip_from` com as
     * faixas do Cloudflare + `real_ip_header CF-Connecting-IP`), e o vhost repassa
     * em X-Forwarded-For. O que faltava era o Laravel CONFIAR nesse salto local:
     * com $proxies nulo ele ignorava o header e gravava o IP do proxy — todos os
     * 286k registros de device_logs ficaram com 127.0.0.1, cegando diagnóstico,
     * antiabuso e geografia.
     *
     * Confiar apenas em loopback é o suficiente e é o mínimo: o PHP só é
     * alcançável por essa cadeia. Um cliente que forje X-Forwarded-For não ganha
     * nada — o nginx APENDA o IP real depois do valor forjado
     * ($proxy_add_x_forwarded_for), e o Symfony percorre a lista da direita para a
     * esquerda descartando proxies confiáveis, chegando no IP real.
     *
     * @var array|string|null
     */
    protected $proxies = ['127.0.0.1', '::1'];

    /**
     * The headers that should be used to detect proxies.
     *
     * @var int
     */
    protected $headers = Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_HOST | Request::HEADER_X_FORWARDED_PORT | Request::HEADER_X_FORWARDED_PROTO | Request::HEADER_X_FORWARDED_AWS_ELB;
}
