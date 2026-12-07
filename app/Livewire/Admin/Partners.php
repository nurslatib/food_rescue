<?php

namespace App\Livewire\Admin;

use App\Actions\Partners\ApprovePartner;
use App\Actions\Partners\RejectPartner;
use App\Actions\Partners\ResumePartner;
use App\Actions\Partners\SuspendPartner;
use App\Enums\PartnerStatus;
use App\Models\Partner;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Модерация заведений (правило 11). По умолчанию открыты заявки на модерации.
 */
#[Title('Заведения')]
class Partners extends Component
{
    #[Url]
    public string $status = 'pending';

    public function mount(): void
    {
        $this->authorize('moderate', Partner::class);
    }

    /**
     * Сотрудников загружаем сразу: в заявке админ проверяет email заявителя.
     *
     * @return Collection<int, Partner>
     */
    #[Computed]
    public function partners(): Collection
    {
        // Неизвестный статус из адресной строки не роняет страницу, а показывает заявки.
        $status = PartnerStatus::tryFrom($this->status) ?? PartnerStatus::Pending;

        return Partner::where('status', $status)
            ->with(['staff' => fn ($query) => $query->orderBy('id')])
            ->oldest()
            ->get();
    }

    /**
     * Сколько заведений в каждом статусе — для подписей вкладок.
     *
     * @return array<string, int>
     */
    #[Computed]
    public function counts(): array
    {
        return Partner::query()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status')
            ->map(fn ($total) => (int) $total)
            ->all();
    }

    public function approve(int $partnerId, ApprovePartner $approve): void
    {
        $this->moderate($partnerId, fn (Partner $partner) => $approve->handle($partner), __('Заведение одобрено.'));
    }

    public function reject(int $partnerId, RejectPartner $reject): void
    {
        $this->moderate($partnerId, fn (Partner $partner) => $reject->handle($partner), __('Заявка отклонена.'));
    }

    public function suspend(int $partnerId, SuspendPartner $suspend): void
    {
        $this->moderate($partnerId, fn (Partner $partner) => $suspend->handle($partner), __('Заведение приостановлено.'));
    }

    public function resume(int $partnerId, ResumePartner $resume): void
    {
        $this->moderate($partnerId, fn (Partner $partner) => $resume->handle($partner), __('Заведение снова активно.'));
    }

    /**
     * @param  callable(Partner): Partner  $action
     */
    private function moderate(int $partnerId, callable $action, string $message): void
    {
        $this->authorize('moderate', Partner::class);

        $action(Partner::findOrFail($partnerId));

        unset($this->partners, $this->counts);
        Flux::toast(variant: 'success', text: $message);
    }
}
