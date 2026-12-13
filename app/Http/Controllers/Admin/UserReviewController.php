<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class UserReviewController extends Controller
{
    public function index(): View
    {
        return view('admin.users.reviews', [
            'accounts' => User::query()
                ->where('role', User::ROLE_USER)
                ->whereIn('account_status', User::ACCOUNT_REVIEW_STATUSES)
                ->orderBy('created_at')
                ->orderBy('id')
                ->paginate(15),
        ]);
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        abort_unless($user->role === User::ROLE_USER, 404);
        abort_unless($user->account_status === User::ACCOUNT_STATUS_PENDING, 404);

        $data = $request->validate([
            'account_status' => [
                'required',
                Rule::in([
                    User::ACCOUNT_STATUS_APPROVED,
                    User::ACCOUNT_STATUS_REJECTED,
                ]),
            ],
        ]);
        $actor = $request->user();

        $statusChanged = DB::transaction(function () use ($data, $user, $actor): bool {
            $account = User::query()->lockForUpdate()->findOrFail($user->id);
            abort_unless($account->role === User::ROLE_USER, 404);
            abort_unless($account->account_status === User::ACCOUNT_STATUS_PENDING, 404);

            if ($account->account_status === $data['account_status']) {
                return false;
            }

            $previousStatus = $account->account_status;
            $account->forceFill([
                'account_status' => $data['account_status'],
            ])->save();

            AuditLog::record(
                $data['account_status'] === User::ACCOUNT_STATUS_APPROVED
                    ? 'user.approved'
                    : 'user.rejected',
                $actor,
                $account,
                [
                    'previous_status' => $previousStatus,
                    'new_status' => $account->account_status,
                ],
            );

            return true;
        });

        $message = $statusChanged
            ? ($data['account_status'] === User::ACCOUNT_STATUS_APPROVED
                ? "La cuenta de {$user->name} fue aprobada."
                : "La cuenta de {$user->name} fue rechazada.")
            : "La cuenta de {$user->name} ya tenía ese estado.";

        return redirect()->route('admin.users.reviews.index')
            ->with('status', $message);
    }
}
