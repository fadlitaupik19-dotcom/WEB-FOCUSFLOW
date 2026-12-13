<?php

namespace App\Exceptions;

use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class Handler extends ExceptionHandler
{
    /**
     * The list of the inputs that are never flashed to the session on validation exceptions.
     *
     * @var array<int, string>
     */
    protected $dontFlash = [
        'current_password',
        'password',
        'password_confirmation',
    ];

    /**
     * Register the exception handling callbacks for the application.
     */
    public function register(): void
    {
        $this->reportable(function (Throwable $e) {
            //
        });

        // Endpoint backend/* selalu menjawab JSON seperti versi PHP native.
        // Detail error hanya masuk log (storage/logs), tidak ke pengunjung.
        $this->renderable(function (Throwable $e, Request $request) {
            if (!$request->is('backend/*')) {
                return null;
            }
            if ($e instanceof HttpExceptionInterface) {
                return response()->json([
                    'success' => false,
                    'error' => $e->getMessage() ?: 'Server bermasalah. Silakan coba lagi nanti.',
                ], $e->getStatusCode());
            }
            return response()->json([
                'success' => false,
                'error' => 'Server bermasalah. Silakan coba lagi nanti.',
            ], 500);
        });
    }
}
