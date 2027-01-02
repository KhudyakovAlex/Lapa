@if ($actor->isAdmin())
    <button type="button" id="client-maintenance" role="switch" disabled
        aria-checked="{{ \App\Services\ClientMaintenance::enabled() ? 'true' : 'false' }}"
        data-url="{{ route('pro.client-maintenance') }}" data-token="{{ csrf_token() }}"
        title="Показывать посетителям заглушку вместо клиентского сайта">
        <span>Сайт в разработке</span>
    </button>
@endif
