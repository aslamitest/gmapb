<?php

namespace App\Http\Controllers;

use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Foundation\Bus\DispatchesJobs;
use Illuminate\Foundation\Validation\ValidatesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Controller as BaseController;

class Controller extends BaseController
{
    use AuthorizesRequests, DispatchesJobs, ValidatesRequests;

    // مسیر خالی برمی‌گرداند تا هاست و پورت سرور داخلی (مثل :8043) هرگز در Location ظاهر نشود.
    protected function relativeRedirect(string $path): RedirectResponse
    {
        $redirect = redirect()->to($path);
        $redirect->setTargetUrl($path);

        return $redirect;
    }
}
