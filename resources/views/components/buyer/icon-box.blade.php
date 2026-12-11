{{-- Иконка в квадрате 40×40. tone: brand — обычные факты, urgent — остаток, когда его мало. --}}
@props(['icon', 'tone' => 'brand'])

<span {{ $attributes->class([
    'flex size-10 shrink-0 items-center justify-center rounded-xl',
    'bg-fr-brand-soft text-fr-brand-soft-ink' => $tone === 'brand',
    'bg-fr-urgent-bg text-fr-urgent-ink' => $tone === 'urgent',
]) }} aria-hidden="true">
    <flux:icon :name="$icon" variant="outline" class="size-5" />
</span>
