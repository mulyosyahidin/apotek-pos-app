<?php

namespace App\Http\Middleware;

use App\Support\PublicReceiptCode;
use App\Support\PublicReceiptHost;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * On the online receipt domain, only receipt pages (/n/<code> and its PDF,
 * /n/<code>/pdf) exist: login,
 * admin pages and the API answer 404 there. Runs before routing, as global
 * middleware, so it covers every route group.
 */
class RestrictPublicReceiptHost
{
    public function handle(Request $request, Closure $next): Response
    {
        $publicHost = PublicReceiptHost::host();

        if (
            $publicHost !== null
            && strcasecmp($request->getHost(), $publicHost) === 0
            && ! preg_match('#^n/'.PublicReceiptCode::PATTERN.'(/pdf)?$#', $request->path())
        ) {
            abort(404);
        }

        return $next($request);
    }
}
