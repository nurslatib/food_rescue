<?php

namespace App\Livewire\Partner;

use App\Actions\Partners\SubmitPartnerApplication;
use App\Enums\District;
use App\Enums\PartnerType;
use App\Models\Partner;
use App\Support\Phone;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Подключить заведение')]
#[Layout('layouts::public')]
class Apply extends Component
{
    public string $name = '';

    public string $type = '';

    public string $district = '';

    public string $address = '';

    public string $phone = '';

    public string $description = '';

    // Точка на карте. По умолчанию центр Бишкека, партнёр двигает маркер.
    public float $lat;

    public float $lng;

    public function mount(): void
    {
        $this->authorize('create', Partner::class);

        $this->lat = config('foodrescue.map.default_lat');
        $this->lng = config('foodrescue.map.default_lng');
        $this->phone = Phone::format(Auth::user()->phone);
    }

    public function submit(SubmitPartnerApplication $submit): void
    {
        $this->authorize('create', Partner::class);

        // Номер нормализуем до проверки: так «0555 12-34-56» тоже подходит.
        $this->phone = Phone::normalize($this->phone) ?? $this->phone;

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:100'],
            'type' => ['required', Rule::enum(PartnerType::class)],
            'district' => ['required', Rule::enum(District::class)],
            'address' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'regex:/^\+996\d{9}$/'],
            'description' => ['nullable', 'string', 'max:1000'],
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
        ], attributes: [
            // Общее название поля name — «имя» человека, а здесь это название заведения.
            'name' => __('название'),
            'phone' => __('телефон заведения'),
        ]);

        $validated['description'] = $validated['description'] ?: null;

        $submit->handle(Auth::user(), $validated);

        $this->redirectRoute('partner.today', navigate: true);
    }

    /**
     * @return array<string, string>
     */
    public function types(): array
    {
        return collect(PartnerType::cases())->mapWithKeys(fn (PartnerType $t) => [$t->value => $t->label()])->all();
    }

    /**
     * @return array<string, string>
     */
    public function districts(): array
    {
        return collect(District::cases())->mapWithKeys(fn (District $d) => [$d->value => $d->label()])->all();
    }
}
