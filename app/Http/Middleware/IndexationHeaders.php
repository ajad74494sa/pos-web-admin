<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class IndexationHeaders
{
    public function handle(Request $request, Closure $next)
    {
        $publicPath = $request->method() === 'GET' && (
            trim($request->path(), '/') === ''
            || $request->is('c/page/*')
            || $request->is('c/blogs')
            || $request->is('c/blog/*')
            || $request->is('c/contact-us')
            || $request->is('catalogue/*/*')
        );

        if ($publicPath && in_array($request->query('lang'), ['ar', 'en'], true)) {
            app()->setLocale($request->query('lang'));
        }

        /** @var Response $response */
        $response = $next($request);
        $isPublicHtml = $publicPath
            && $response->isSuccessful()
            && str_contains((string) $response->headers->get('Content-Type'), 'text/html');

        if ($isPublicHtml) {
            $response->headers->remove('X-Robots-Tag');
        } else {
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow, noarchive');
        }

        return $response;
    }
}
