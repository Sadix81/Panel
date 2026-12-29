<?php

namespace Modules\Auth\Services;

use App\Models\User;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Auth\Emails\LoginMail;
use Modules\Auth\Emails\RegisterMail;
use Modules\ForgotPassword\Emails\ForgotPasswordMail;

class AccountChallenges
{
    private function digest(string $value): string
    {
        return hash_hmac('sha256', $value, config('app.key'));
    }

    private function state(User $user): string
    {
        return $this->digest($user->email.'|'.$user->mobile.'|'.$user->getAuthPassword().'|'.(int) $user->twofactor);
    }

    public function issue(User $user, string $purpose): string
    {
        return $this->dispatch($user, $purpose);
    }

    public function issueReset(User $user, ?CustomerSms $sms): string
    {
        return $this->dispatch($user, 'reset', $sms);
    }

    private function dispatch(User $user, string $purpose, ?CustomerSms $sms = null): string
    {
        $id = (string) Str::uuid();
        $code = (string) random_int(100000, 999999);
        DB::transaction(function () use ($user, $purpose, $id, $code) {
            $locked = User::lockForUpdate()->findOrFail($user->id);
            abort_unless(hash_equals($this->state($user), $this->state($locked)), 409);
            DB::table('account_challenges')->updateOrInsert(['user_id' => $user->id, 'purpose' => $purpose], [
                'id' => $id, 'proof' => $this->digest($id.$code),
                'account_state' => $this->state($locked), 'attempts' => 0, 'expires_at' => ($purpose === 'invite' ? now()->addDay() : now()->addMinutes(5)),
            ]);
        });
        if ($sms) {
            $sms->send($user->mobile, $code);

            return $id;
        }
        if ($purpose === 'invite') {
            Mail::raw("دعوت به پنل\nشناسه دعوت: {$id}\nکد تأیید: {$code}", fn ($message) => $message->to($user->email)->subject('دعوت به پنل'));

            return $id;
        }
        $mail = match ($purpose) {
            'login' => new LoginMail($user->username, $code),
            'verify' => new RegisterMail($user->username, $code),
            'reset' => new ForgotPasswordMail($user->username, $code),
        };
        Mail::to($user->email)->send($mail);

        return $id;
    }

    public function consume(string $id, string $proof, string $purpose, Closure $action): mixed
    {
        $result = DB::transaction(function () use ($id, $proof, $purpose, $action) {
            $query = DB::table('account_challenges')->where('id', $id)->where('purpose', $purpose);
            $owner = (clone $query)->value('user_id');
            $user = $owner ? User::lockForUpdate()->find($owner) : null;
            $record = $query->lockForUpdate()->first();
            if (! $user || ! $record || $record->expires_at <= now()->toDateTimeString()
                || $record->attempts >= 5 || ! hash_equals($record->account_state, $this->state($user))) {
                return null;
            }
            if (! hash_equals($record->proof, $this->digest($id.$proof))) {
                $query->increment('attempts');

                return null;
            }
            $query->delete();

            return $action($user);
        }, 3);
        if ($result === null) {
            throw ValidationException::withMessages(['code' => 'کد یا مجوز نامعتبر یا منقضی شده است.']);
        }

        return $result;
    }

    public function resetGrant(User $user): array
    {
        $token = Str::random(64);
        $id = (string) Str::uuid();
        DB::table('account_challenges')->updateOrInsert(['user_id' => $user->id, 'purpose' => 'change-password'], [
            'id' => $id, 'proof' => $this->digest($id.$token), 'account_state' => $this->state($user),
            'attempts' => 0, 'expires_at' => now()->addMinutes(5),
        ]);

        return ['challenge_id' => $id, 'reset_token' => $token];
    }

    public static function revoke(User $user): void
    {
        $tokens = DB::table('oauth_access_tokens')->where('user_id', $user->id);
        DB::table('oauth_refresh_tokens')->whereIn('access_token_id', (clone $tokens)->select('id'))->update(['revoked' => true]);
        $tokens->update(['revoked' => true]);
        DB::table('account_challenges')->where('user_id', $user->id)->delete();
        DB::table('sessions')->where('user_id', $user->id)->delete();
    }
}
