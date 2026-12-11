{{-- Статус брони в истории. reserved в истории — срок выдачи прошёл, а планировщик ещё
     не отметил no-show: для покупателя это одно и то же, поэтому подпись та же. --}}
@props(['reservation'])

@php($status = $reservation->status === \App\Enums\ReservationStatus::Reserved ? \App\Enums\ReservationStatus::NoShow : $reservation->status)

<span {{ $attributes->class('fr-badge inline-flex rounded-full px-3 py-1.5 whitespace-nowrap '.$status->buyerBadgeClasses()) }}>{{ $status->label() }}</span>
