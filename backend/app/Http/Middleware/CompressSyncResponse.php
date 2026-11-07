<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * يضغط صفحات السحب: JSON المتكرّر يصغر نحو 11 مرة، وأوّلُ مزامنةٍ هي أثقلُ ما ينزل على شبكة الهاتف.
 *
 * في التطبيق لا في الخادم الأمامي، فلا يتوقف على إعدادات الاستضافة. وعميلُ Dart يفكّه وحده.
 */
class CompressSyncResponse
{
    private const int MINIMUM_BYTES = 1024;

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $content = $response->getContent();

        if (is_string($content)
            && strlen($content) >= self::MINIMUM_BYTES
            && function_exists('gzencode')
            && str_contains((string) $request->header('Accept-Encoding'), 'gzip')
            && ! $response->headers->has('Content-Encoding')) {
            $response->setContent(gzencode($content, 6));
            $response->headers->set('Content-Encoding', 'gzip');
            $response->headers->set('Vary', 'Accept-Encoding', false);
            $response->headers->remove('Content-Length');
        }

        return $response;
    }
}
