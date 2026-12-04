<?php

namespace App\Modules\Dashboard\Http\Middleware;

use App\Modules\BoxOffice\Services\CashRegister\CashCutReview;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Solo administradores o usuarios con el privilegio "Cortes de caja".
 */
class EnsureCashCutReviewer
{
    public function __construct(private readonly CashCutReview $review) {}

    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($this->review->canReview($request->user()), 403);

        return $next($request);
    }
}
