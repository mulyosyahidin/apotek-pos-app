<?php

namespace App\Http\Controllers;

abstract class Controller
{
    /**
     * Items per page from the request, kept between 1 and $max so a request
     * like ?per_page=1000000 cannot load the whole table (bug #18).
     */
    protected function perPage(int $default = 10, int $max = 100): int
    {
        $perPage = filter_var(request('per_page'), FILTER_VALIDATE_INT);

        if ($perPage === false) {
            return $default;
        }

        return max(1, min($perPage, $max));
    }
}
