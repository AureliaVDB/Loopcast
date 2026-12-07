<?php

namespace App\Http\Controllers;

use App\Enums\DataRequestStatus;
use App\Enums\DataRequestType;
use App\Mail\ErasureRequested;
use App\Models\DataRequest;
use App\Models\User;
use App\Services\Privacy\DataExport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

/**
 * The customer's GDPR rights, self-service:
 * - export: download everything we keep about me, right away (article 15 and 20)
 * - erasure: ask to delete my account; staff carry it out in /admin (article 17), because
 *   open invoices, refunds and the legal retention of invoices need a human look first.
 */
class PrivacyController extends Controller
{
    public function export(Request $request, DataExport $export): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        DataRequest::create([
            'user_id' => $user->id, 'type' => DataRequestType::Export, 'status' => DataRequestStatus::Done,
            'handled_at' => now(), 'outcome' => 'Self-service download',
        ]);

        return response()->json($export->for($user), 200, [
            'Content-Disposition' => 'attachment; filename="loopcasts-my-data-'.now()->format('Y-m-d').'.json"',
            'Cache-Control' => 'no-store',
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public function requestErasure(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $data = $request->validate([
            'password' => ['required', 'string'],
            'reason' => ['nullable', 'string', 'max:1000'],
        ]);

        // Someone at an unlocked laptop must not be able to delete the account.
        if ($user->password === null || ! Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages(['password' => 'That password is not correct.']);
        }

        $open = DataRequest::where('user_id', $user->id)->where('type', DataRequestType::Erasure)
            ->where('status', DataRequestStatus::Open)->exists();

        if (! $open) {
            $dataRequest = DataRequest::create(['user_id' => $user->id, 'type' => DataRequestType::Erasure, 'reason' => $data['reason'] ?? null]);
            Mail::to(config('loopcast.support_email'))->send(new ErasureRequested($dataRequest));
        }

        return back()->with('status', 'Your request to delete your account has been received. We handle it within one month and mail you when it is done.');
    }
}
