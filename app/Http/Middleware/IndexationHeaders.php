<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class IndexationHeaders
{
    private function isPublicPath(Request $request): bool
    {
        return $request->method() === 'GET' && (
            trim($request->path(), '/') === ''
            || $request->is('c/page/*')
            || $request->is('c/blogs')
            || $request->is('c/blog/*')
            || $request->is('c/contact-us')
            || $request->is('catalogue/*/*')
        );
    }

    public function handle(Request $request, Closure $next)
    {
        $publicPath = $this->isPublicPath($request);

        if ($publicPath && in_array($request->query('lang'), ['ar', 'en'], true)) {
            app()->setLocale($request->query('lang'));
        }

        /** @var Response $response */
        $response = $next($request);
        $isPublicHtml = $publicPath
            && $response->isSuccessful()
            && str_contains((string) $response->headers->get('Content-Type'), 'text/html');

        if ($isPublicHtml) {
            $response->headers->set('X-Robots-Tag', 'index, follow');
        } else {
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow, noarchive');
        }

        return $response;
    }

    public function terminate(Request $request, Response $response): void
    {
        if (!$this->isPublicPath($request) || !$response->isSuccessful()
            || !str_contains((string) $response->headers->get('Content-Type'), 'text/html')) {
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow, noarchive');
            return;
        }

        $response->headers->set('X-Robots-Tag', 'index, follow');
    }
}
