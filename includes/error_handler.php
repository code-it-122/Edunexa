<?php
/**
 * CASPA School OS / EduNexa – Global Exception & Error Handler (Step 1)
 *
 * Ensures uncaught exceptions and PHP errors never produce a blank 200/500 page.
 * - API requests receive clean JSON ({ ok: false, error: ... }).
 * - HTML pages receive a styled error card.
 * - When APP_DEBUG is false, details are logged via error_log() and no stack trace is shown.
 */
declare(strict_types=1);

if (!defined('EDUNEXA_ERROR_HANDLER_REGISTERED')) {
    define('EDUNEXA_ERROR_HANDLER_REGISTERED', true);

    $isDebug = defined('APP_DEBUG') && APP_DEBUG;
    ini_set('display_errors', $isDebug ? '1' : '0');
    ini_set('log_errors', '1');

    set_exception_handler(static function (Throwable $e): void {
        $isDebug = defined('APP_DEBUG') && APP_DEBUG;
        error_log(sprintf(
            '[EduNexa Uncaught %s] %s in %s:%d',
            get_class($e),
            $e->getMessage(),
            $e->getFile(),
            $e->getLine()
        ));

        if (!headers_sent()) {
            http_response_code(500);
        }

        $isApi = str_contains($_SERVER['REQUEST_URI'] ?? '', '/api/')
            || str_contains($_SERVER['SCRIPT_NAME'] ?? '', '/api/');

        if ($isApi) {
            if (!headers_sent()) {
                header('Content-Type: application/json; charset=utf-8');
            }
            echo json_encode([
                'ok'    => false,
                'error' => $isDebug ? $e->getMessage() : 'An unexpected server error occurred.',
            ]);
            exit;
        }

        $msg = $isDebug
            ? htmlspecialchars($e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')', ENT_QUOTES, 'UTF-8')
            : 'An unexpected error occurred. Please try again or contact the administrator.';

        echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Error — EduNexa</title></head>'
            . '<body style="font-family:system-ui,sans-serif;background:#F5F7FB;color:#1F2937;display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0;padding:20px;">'
            . '<div style="max-width:480px;background:#FFFFFF;border:1px solid #E3E8F2;border-radius:12px;padding:28px;box-shadow:0 4px 16px rgba(27,34,137,0.08);">'
            . '<h1 style="margin:0 0 10px;font-size:20px;color:#1B2289;">Something went wrong</h1>'
            . '<p style="margin:0 0 16px;font-size:14px;color:#6B7280;line-height:1.5;">' . $msg . '</p>'
            . '<a href="javascript:history.back()" style="display:inline-block;background:#1B2289;color:#FFFFFF;text-decoration:none;padding:8px 16px;border-radius:8px;font-size:14px;">Go Back</a>'
            . '</div></body></html>';
        exit;
    });
}
