<?php

namespace App\Http\Controllers;

use App\Mail\BoardsWaiting;
use App\Models\BattlenetDashboardBoard;
use App\Models\BattlenetPublishedBoard;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;

/** Cloud Tasks job, queued once a day from the VM: emails the admin when dashboard boards are waiting. */
class BoardsWaitingWorkerController extends Controller
{
    private const SENT_KEY = 'boards_waiting_emailed_on';

    public function send(): JsonResponse
    {
        $waiting = BattlenetPublishedBoard::toReview()->get()->map(fn ($board) => $board->waiting['name'])->all();
        $flagged = BattlenetDashboardBoard::toReview()->pluck('name')->concat(BattlenetPublishedBoard::reported()->pluck('name'))->all();
        $address = config('mail.admin_address');
        $cache = Cache::store('database');
        $today = now()->toDateString();

        // A retried task sends no second email
        if ((! $waiting && ! $flagged) || ! $address || $cache->get(self::SENT_KEY) === $today) {
            return response()->json(['sent' => false]);
        }

        Mail::to($address)->send(new BoardsWaiting($waiting, $flagged));
        $cache->put(self::SENT_KEY, $today, now()->addDays(2));

        return response()->json(['sent' => true]);
    }
}
