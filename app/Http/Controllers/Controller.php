<?php

namespace App\Http\Controllers;

use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Foundation\Validation\ValidatesRequests;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller as BaseController;

class Controller extends BaseController
{
    use AuthorizesRequests, ValidatesRequests;

    protected function resolvePerPage(Request $request): int
    {
        $perPage = (int) $request->input('per_page');

        return in_array($perPage, [7, 14, 21, 28, 35, 70], true) ? $perPage : 7;
    }
}
