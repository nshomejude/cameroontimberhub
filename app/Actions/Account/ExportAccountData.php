<?php

declare(strict_types=1);

namespace App\Actions\Account;

use App\Models\Consent;
use App\Models\Message;
use App\Models\Order;
use App\Models\Quote;
use App\Models\Rfq;
use App\Models\User;

/**
 * Personal-data export for `GET /api/v1/auth/me/export` and the web
 * `GET /account/export` button.
 *
 * Builds an explicit allow-list per section (never `toArray()` on a model), so
 * secrets (password hash, remember token, 2FA secret / recovery codes, API
 * and device tokens) and other people's data can never leak by a column being
 * added later. Everything is scoped by the caller's own id / memberships.
 */
class ExportAccountData
{
    /** @return array<string, mixed> */
    public function __invoke(User $user): array
    {
        $companyIds = $user->companies()->pluck('companies.id');

        $rfqs = Rfq::query()->where('user_id', $user->getKey())->orderBy('id')->get();

        return [
            'exported_at' => now()->toIso8601String(),
            'profile' => [
                'id' => $user->getKey(),
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'locale' => $user->locale,
                'email_verified_at' => $user->email_verified_at?->toIso8601String(),
                'two_factor_enabled' => $user->hasTwoFactorEnabled(),
                'created_at' => $user->created_at?->toIso8601String(),
                'last_login_at' => $user->last_login_at?->toIso8601String(),
            ],
            'companies' => $user->companies()->get()->map(fn ($c) => [
                'id' => $c->getKey(),
                'name' => $c->name,
                'role' => $this->roleValue($c->pivot?->role),
                'joined_at' => $c->pivot?->created_at,
            ])->values()->all(),
            'rfqs' => $rfqs->map(fn (Rfq $r) => [
                'reference_code' => $r->reference_code,
                'status' => $this->enumValue($r->status),
                'buyer_name' => $r->buyer_name,
                'buyer_company' => $r->buyer_company,
                'buyer_email' => $r->buyer_email,
                'buyer_phone' => $r->buyer_phone,
                'destination_country_code' => $r->destination_country_code,
                'incoterm' => $r->incoterm,
                'target_amount' => $r->target_amount,
                'target_currency' => $r->target_currency,
                'deadline' => $r->deadline?->toDateString(),
                'shipping_port' => $r->shipping_port,
                'notes' => $r->notes,
                'created_at' => $r->created_at?->toIso8601String(),
            ])->all(),
            'quotes' => $this->quotes($rfqs->pluck('id'), $companyIds),
            'orders' => Order::query()->where('user_id', $user->getKey())->orderBy('id')->get()
                ->map(fn (Order $o) => [
                    'reference_code' => $o->reference_code,
                    'status' => $this->enumValue($o->status),
                    'supplier_name' => $o->supplier_name,
                    'currency' => $o->currency,
                    'total_amount' => $o->total_amount,
                    'payment_status' => $this->enumValue($o->payment_status),
                    'awarded_at' => $o->awarded_at?->toIso8601String(),
                    'cancelled_at' => $o->cancelled_at?->toIso8601String(),
                ])->all(),
            'messages_sent' => Message::query()->where('sender_user_id', $user->getKey())->orderBy('id')->get()
                ->map(fn (Message $m) => [
                    'id' => $m->getKey(),
                    'conversation_id' => $m->conversation_id,
                    'type' => $this->enumValue($m->type),
                    'body' => $m->body,
                    'sent_at' => $m->created_at?->toIso8601String(),
                ])->all(),
            'favorites' => $user->favorites()->get()->map(fn ($f) => [
                'type' => class_basename($f->favoritable_type),
                'id' => $f->favoritable_id,
                'created_at' => $f->created_at?->toIso8601String(),
            ])->all(),
            'follows' => $user->follows()->get()->map(fn ($f) => [
                'type' => class_basename($f->followable_type),
                'id' => $f->followable_id,
                'created_at' => $f->created_at?->toIso8601String(),
            ])->all(),
            'notifications' => $user->notifications()->orderBy('created_at')->get()->map(fn ($n) => [
                'id' => $n->id,
                'type' => $n->type,
                'data' => $n->data,
                'read_at' => $n->read_at?->toIso8601String(),
                'created_at' => $n->created_at?->toIso8601String(),
            ])->all(),
            'consents' => Consent::query()
                ->where(fn ($q) => $q
                    ->where(fn ($w) => $w->where('subject_type', $user->getMorphClass())->where('subject_id', $user->getKey()))
                    ->orWhere(fn ($w) => $w->where('subject_type', (new Rfq)->getMorphClass())->whereIn('subject_id', $rfqs->pluck('id'))))
                ->orderBy('id')->get()
                ->map(fn (Consent $c) => [
                    'purpose' => $this->enumValue($c->purpose),
                    'subject_type' => class_basename($c->subject_type),
                    'subject_id' => $c->subject_id,
                    'granted_at' => $c->granted_at?->toIso8601String(),
                    'revoked_at' => $c->revoked_at?->toIso8601String(),
                ])->all(),
        ];
    }

    /** @return list<array<string, mixed>> */
    private function quotes($rfqIds, $companyIds): array
    {
        return Quote::query()
            ->where(fn ($q) => $q->whereIn('rfq_id', $rfqIds)->orWhereIn('company_id', $companyIds))
            ->orderBy('id')->get()
            ->map(fn (Quote $q) => [
                'reference_code' => $q->reference_code,
                'status' => $this->enumValue($q->status),
                'currency' => $q->currency,
                'total_amount' => $q->total_amount,
                'submitted_at' => $q->submitted_at?->toIso8601String(),
                'decided_at' => $q->decided_at?->toIso8601String(),
            ])->all();
    }

    private function enumValue(mixed $v): mixed
    {
        return $v instanceof \BackedEnum ? $v->value : $v;
    }

    private function roleValue(mixed $v): mixed
    {
        return $this->enumValue($v);
    }
}