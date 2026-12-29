<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class PersianApi
{
    public function handle(Request $request, Closure $next): Response
    {
        app()->setLocale('fa');

        return self::errors($next($request));
    }

    public static function errors(Response $response): Response
    {
        if (! $response instanceof JsonResponse || $response->getStatusCode() < 400) {
            return $response;
        }

        $data = $response->getData(true);
        if (! is_array($data)) {
            return $response;
        }

        $defaults = [
            400 => 'درخواست نامعتبر است.',
            401 => 'برای ادامه وارد حساب شوید یا اطلاعات ورود را دوباره بررسی کنید.',
            402 => 'پرداخت ناموفق بود. فروشگاه برای این تلاش وجهی دریافت نکرد.',
            403 => 'به این عملیات دسترسی ندارید.',
            404 => 'مورد درخواستی یافت نشد.',
            405 => 'روش درخواست مجاز نیست.',
            409 => 'این عملیات با وضعیت فعلی قابل انجام نیست.',
            413 => 'حجم فایل یا درخواست بیش از حد مجاز است.',
            419 => 'نشست منقضی شده است. دوباره وارد شوید.',
            422 => 'اطلاعات واردشده را بررسی کنید.',
            429 => 'تعداد درخواست‌ها بیش از حد مجاز است. کمی بعد دوباره تلاش کنید.',
            503 => 'سرویس موقتاً در دسترس نیست.',
        ];
        if (! is_string($data['message'] ?? null) || ! preg_match('/\p{Arabic}/u', $data['message'])) {
            $data['message'] = $defaults[$response->getStatusCode()] ?? 'در انجام درخواست خطایی رخ داد.';
        }

        foreach ($data['errors'] ?? [] as $field => $messages) {
            $data['errors'][$field] = array_map(
                fn ($message) => is_string($message) && preg_match('/\p{Arabic}/u', $message)
                    ? $message : 'مقدار این فیلد معتبر نیست.',
                (array) $messages,
            );
        }

        unset($data['exception'], $data['file'], $data['line'], $data['trace'], $data['error']);

        return $response->setData($data);
    }
}
