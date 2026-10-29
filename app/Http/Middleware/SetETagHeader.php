<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetETagHeader
{
    /**
     * Handle an incoming request and apply HTTP conditional GET caching headers.
     */
    public function handle(Request $request, Closure $next): Response
    {
        /** @var Response $response */
        $response = $next($request);

        // Only handle successful GET and HEAD responses
        if (! $request->isMethodSafe() || $response->getStatusCode() !== 200) {
            return $response;
        }

        $content = $response->getContent();
        if ($content === false || $content === '') {
            return $response;
        }

        $etag = null;
        if ($response instanceof \Illuminate\Http\JsonResponse) {
            $data = $response->getData(true);
            if (is_array($data) && isset($data['data'])) {
                $etag = md5((string) json_encode($data['data']));
            }
        }

        if ($etag === null) {
            $etag = md5($content);
        }

        $response->setEtag($etag);
        $response->headers->set('Cache-Control', 'private, max-age=60, must-revalidate');

        $ifNoneMatch = $request->header('If-None-Match');
        if ($ifNoneMatch !== null) {
            $cleanIfNoneMatch = trim(trim($ifNoneMatch), '"');
            if ($cleanIfNoneMatch === $etag || $cleanIfNoneMatch === 'W/'.$etag || $ifNoneMatch === '*') {
                $response->setStatusCode(304);
                $response->setContent('');
            }
        }

        return $response;
    }
}
