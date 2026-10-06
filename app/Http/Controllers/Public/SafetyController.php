<?php

namespace App\Http\Controllers\Public;

use App\Enums\ReportableKind;
use App\Enums\ReportReason;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Product;
use App\Models\User;
use App\Services\ContentReportService;
use App\Services\UserBlockService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Website surface for blocking users and reporting content. */
class SafetyController extends Controller
{
    public function __construct(
        private readonly UserBlockService $blocks,
        private readonly ContentReportService $reports,
    ) {}

    public function block(Request $request, User $user): RedirectResponse
    {
        abort_if($user->is($request->user()), 422, __('safety_web.cannot_block_self'));

        $this->blocks->block($request->user(), $user);

        return redirect($this->returnUrl($request))->with('status', __('safety_web.blocked_flash'));
    }

    public function unblock(Request $request, User $user): RedirectResponse
    {
        $this->blocks->unblock($request->user(), $user);

        return redirect($this->returnUrl($request))->with('status', __('safety_web.unblocked_flash'));
    }

    public function create(Request $request): View
    {
        [$kind, $id] = $this->target($request->query('type'), $request->query('id'));

        abort_unless($this->reports->canReport($request->user(), $kind, $id), 404);

        return view('public.safety.report', [
            'kind' => $kind,
            'targetId' => $id,
            'targetLabel' => $this->label($request->user(), $kind, $id),
            'reasons' => ReportReason::cases(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(array_column(ReportableKind::cases(), 'value'))],
            'id' => ['required', 'integer', 'min:1'],
            'reason' => ['required', Rule::in(array_column(ReportReason::cases(), 'value'))],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        try {
            $this->reports->report(
                $request->user(),
                ReportableKind::from($data['type']),
                (int) $data['id'],
                ReportReason::from($data['reason']),
                filled($data['note'] ?? null) ? trim($data['note']) : null,
            );
        } catch (ValidationException $e) {
            if (isset($e->errors()['target'])) {
                return redirect()->back()->withInput()->withErrors(['target' => __('safety_web.invalid_target')]);
            }
            throw $e;
        }

        return redirect()
            ->route('safety.report.create', ['type' => $data['type'], 'id' => $data['id']])
            ->with('status', __('safety_web.thanks'));
    }

    /** @return array{0: ReportableKind, 1: int} */
    private function target(mixed $type, mixed $id): array
    {
        $kind = is_string($type) ? ReportableKind::tryFrom($type) : null;
        abort_if($kind === null || ! is_numeric($id) || (int) $id < 1, 404);

        return [$kind, (int) $id];
    }

    /** Only a name or title is ever shown, never message text. */
    private function label(User $viewer, ReportableKind $kind, int $id): string
    {
        $name = match ($kind) {
            ReportableKind::Message => ($m = Message::query()->with('conversation')->find($id))
                ? __('safety_web.target_message', ['name' => $m->conversation?->counterpartyName($viewer) ?? ''])
                : '',
            ReportableKind::Conversation => ($c = Conversation::query()->find($id))
                ? __('safety_web.target_conversation', ['name' => $c->counterpartyName($viewer)])
                : '',
            ReportableKind::Product => __('safety_web.target_product', ['name' => (string) Product::query()->whereKey($id)->value('name')]),
            ReportableKind::Company => __('safety_web.target_company', ['name' => (string) Company::query()->find($id)?->name]),
            ReportableKind::User => __('safety_web.target_user', ['name' => (string) User::query()->whereKey($id)->value('name')]),
        };

        return $name;
    }

    /** Same-site redirect only (open-redirect safe). */
    private function returnUrl(Request $request): string
    {
        $back = (string) $request->input('return', '');

        return str_starts_with($back, '/') && ! str_starts_with($back, '//')
            ? $back
            : route('account.settings');
    }
}
