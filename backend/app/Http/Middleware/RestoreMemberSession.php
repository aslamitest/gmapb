<?php

namespace App\Http\Middleware;

use App\Models\GroupMember;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class RestoreMemberSession
{
    public const COOKIE = 'gmap_member';

    public function handle(Request $request, Closure $next)
    {
        $clearCookie = false;

        if ($request->session()->has('member_id')) {
            $member = GroupMember::find($request->session()->get('member_id'));
            if ($member && hash_equals((string) $member->token, (string) $request->session()->get('member_token'))) {
                $this->authenticateMember($member);
                return $next($request);
            }

            $request->session()->forget(['member_id', 'group_id', 'member_token']);
            $clearCookie = true;
        }

        $token = $request->cookie(self::COOKIE);
        if (is_string($token) && $token !== '') {
            $member = GroupMember::where('token', $token)->first();
            if ($member) {
                $request->session()->put([
                    'member_id' => $member->id,
                    'group_id' => $member->group_id,
                    'member_token' => $member->token,
                ]);
                $this->authenticateMember($member);

                return $next($request);
            }

            $clearCookie = true;
        }

        $response = $next($request);
        if ($clearCookie) {
            $response->withCookie(cookie()->forget(self::COOKIE));
        }

        return $response;
    }

    private function authenticateMember(GroupMember $member): void
    {
        if ($member->user_id && !Auth::check()) {
            Auth::loginUsingId($member->user_id);
        }
    }
}
