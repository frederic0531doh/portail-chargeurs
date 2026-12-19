<?php

namespace App\Exceptions;

use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/** Format unique des erreurs de l'API : `{ message, code, errors? }` (docs/portail/api.md). */
final class ApiErrorRenderer
{
    private const CODES = [
        400 => 'bad_request',
        401 => 'auth.unauthenticated',
        403 => 'auth.forbidden',
        404 => 'not_found',
        405 => 'method_not_allowed',
        413 => 'payload_too_large',
        422 => 'validation.failed',
        429 => 'rate_limited',
        503 => 'maintenance',
    ];

    public function __invoke(Throwable $e): JsonResponse
    {
        $status = match (true) {
            $e instanceof ValidationException => 422,
            $e instanceof AuthenticationException => 401,
            $e instanceof HttpExceptionInterface => $e->getStatusCode(),
            default => 500,
        };
        $headers = $e instanceof HttpExceptionInterface ? $e->getHeaders() : [];

        $body = [
            'message' => $this->message($e, $status),
            'code' => $e instanceof PortailException ? $e->errorCode : (self::CODES[$status] ?? ($status >= 500 ? 'server_error' : 'http_'.$status)),
        ];

        if ($e instanceof ValidationException) {
            $body['errors'] = $e->errors();
        }

        if (isset($headers['Retry-After'])) {
            $body['retry_after'] = (int) $headers['Retry-After'];
        }

        if ($e instanceof PortailException) {
            $body += $e->extra;
        }

        if ($status === 500 && config('app.debug')) {
            $body['debug'] = ['exception' => $e::class, 'message' => $e->getMessage(), 'at' => $e->getFile().':'.$e->getLine()];
        }

        return new JsonResponse($body, $status, $headers);
    }

    /** Messages génériques : le texte interne d'une exception (nom de modèle, SQL) n'est jamais exposé. */
    private function message(Throwable $e, int $status): string
    {
        return match (true) {
            $e instanceof PortailException, $e instanceof ValidationException => $e->getMessage(),
            isset(self::CODES[$status]) => __('api.http.'.$status),
            $status >= 500 => __('api.http.500'),
            default => __('api.http.400'),
        };
    }
}
