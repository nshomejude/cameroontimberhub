<?php

namespace App\Http\Controllers\Public;

use App\Enums\CompanyStatus;
use App\Enums\CompanyUserRole;
use App\Enums\OrganisationType;
use App\Http\Controllers\Controller;
use App\Models\CompanyClaimInvite;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Spatie\Permission\Models\Role;

/**
 * One-click claim of a researched directory listing. GET only renders a
 * confirmation page (mail scanners pre-fetch links); the POST does the work.
 */
class ListingClaimController extends Controller
{
    public function show(Request $request, CompanyClaimInvite $invite): View
    {
        return view('public.listing-claim.show', [
            'invite' => $invite,
            'usable' => $invite->isUsable(),
            'action' => $request->fullUrl(),
        ]);
    }

    public function claim(Request $request, CompanyClaimInvite $invite): RedirectResponse
    {
        abort_unless($invite->isUsable(), 410);

        $user = DB::transaction(function () use ($invite): User {
            $company = $invite->company()->lockForUpdate()->first();
            abort_unless($company->isUnclaimedListing(), 410);

            $user = User::whereRaw('lower(email) = ?', [$invite->email])->first()
                ?? User::create([
                    'name' => $company->name,
                    'email' => $invite->email,
                    'password' => Str::random(40),
                ]);

            if ($user->email_verified_at === null) {
                $user->forceFill(['email_verified_at' => now()])->save();
            }

            $company->users()->attach($user, ['role' => CompanyUserRole::Owner->value, 'is_primary' => true]);
            $company->forceFill(['status' => CompanyStatus::Pending, 'created_by' => $company->created_by ?? $user->id])->save();

            $role = match ($company->type) {
                OrganisationType::Processor => 'processor',
                OrganisationType::Logistics => 'logistics_partner',
                default => 'supplier',
            };
            $user->assignRole(Role::findOrCreate($role, 'web'));

            $invite->forceFill(['claimed_at' => now(), 'claimed_by_user_id' => $user->id])->save();

            activity()->performedOn($company)->causedBy($user)
                ->withProperties(['invite_id' => $invite->id, 'email' => $invite->email])
                ->log('listing_claimed');

            return $user;
        });

        Auth::login($user);
        $request->session()->regenerate();

        return redirect('/dashboard');
    }

    public function unsubscribeShow(CompanyClaimInvite $invite): View
    {
        return view('public.listing-claim.unsubscribe', ['invite' => $invite, 'done' => false]);
    }

    public function unsubscribe(CompanyClaimInvite $invite): View
    {
        CompanyClaimInvite::where('email', $invite->email)->whereNull('unsubscribed_at')->update(['unsubscribed_at' => now()]);

        return view('public.listing-claim.unsubscribe', ['invite' => $invite, 'done' => true]);
    }
}
