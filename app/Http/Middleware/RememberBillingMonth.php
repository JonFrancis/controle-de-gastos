<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RememberBillingMonth
{
    public function handle(Request $request, Closure $next): Response
    {
        $month = $request->query('month');
        if (is_string($month) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
            $request->session()->put('billing_month', $month);
        } elseif ($month === null && $request->session()->has('billing_month')) {
            $request->query->set('month', $request->session()->get('billing_month', now()->format('Y-m')));
        }

        return $next($request);
    }
}
