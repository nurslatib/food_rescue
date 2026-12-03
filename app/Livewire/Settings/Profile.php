<?php

namespace App\Livewire\Settings;

use App\Concerns\ProfileValidationRules;
use App\Enums\Locale;
use App\Support\Phone;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Профиль')]
class Profile extends Component
{
    use ProfileValidationRules;

    public string $name = '';

    public string $email = '';

    public string $locale = '';

    /**
     * Телефон только показываем: это логин, в форме он не меняется.
     * #[Locked] не даёт подменить значение из браузера.
     */
    #[Locked]
    public string $phone = '';

    public function mount(): void
    {
        $user = Auth::user();

        $this->name = $user->name;
        $this->email = (string) $user->email;
        $this->locale = $user->locale->value;
        $this->phone = Phone::format($user->phone);
    }

    public function updateProfileInformation(): void
    {
        $user = Auth::user();

        $this->email = Str::lower(trim($this->email));

        $validated = $this->validate($this->profileRules($user->id));

        $user->update([
            'name' => $validated['name'],
            'email' => $validated['email'] !== '' ? $validated['email'] : null,
            'locale' => $validated['locale'],
        ]);

        if ($user->wasChanged('locale')) {
            // Новый язык применится только к новой странице, поэтому перезагружаем её.
            session()->put('locale', $user->locale->value);
            $this->redirectRoute('profile.edit', navigate: true);

            return;
        }

        Flux::toast(variant: 'success', text: __('Профиль сохранён.'));
    }

    /**
     * @return array<string, string>
     */
    public function locales(): array
    {
        $options = [];

        foreach (Locale::cases() as $locale) {
            $options[$locale->value] = $locale->label();
        }

        return $options;
    }
}
