<?php

namespace App\Http\Controllers\Pro;

use App\Http\Controllers\Controller;
use App\Models\DeviceProtocol;
use App\Models\HubFirmwareVersion;
use App\Models\Marketplace;
use App\Services\MarketplaceDirectory;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class DirectoryController extends Controller
{
    public function protocols()
    {
        return view('pro.directories.index', [
            'title' => 'Протоколы',
            'directory' => 'protocols',
            'entries' => DeviceProtocol::orderByRaw("case when code = 'none' then 0 else 1 end")->orderBy('title')->get(),
            'logos' => $this->logos(),
        ]);
    }

    public function marketplaces(MarketplaceDirectory $directory)
    {
        return view('pro.directories.index', [
            'title' => 'Маркетплейсы',
            'directory' => 'marketplace-directory',
            'entries' => $directory->entries,
            'logos' => $this->logos(),
        ]);
    }

    public function versions()
    {
        return view('pro.directories.versions', [
            'title' => 'Версии прошивки',
            'directory' => 'firmware-versions',
            'entries' => HubFirmwareVersion::orderBy('title')->get(),
        ]);
    }

    public function saveVersion(Request $request): RedirectResponse
    {
        $version = $request->route('version');
        $entry = $version === null ? new HubFirmwareVersion : HubFirmwareVersion::findOrFail($version);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255', Rule::unique($entry->getTable())->ignore($entry->id)],
        ], [
            'title.required' => 'Укажите версию.',
            'title.max' => 'Версия не должна быть длиннее 255 символов.',
            'title.unique' => 'Такая версия уже есть.',
        ]);

        try {
            $entry->fill($data)->save();
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['title' => 'Такая версия уже есть.']);
        }

        return to_route('pro.firmware-versions.index')->with('status', 'Версия сохранена.');
    }

    public function saveProtocol(Request $request, ?DeviceProtocol $protocol = null): RedirectResponse
    {
        $data = $this->validateEntry($request, 'device_protocols', $protocol === null);

        try {
            if ($protocol) {
                $protocol->update($data);
            } else {
                DeviceProtocol::create($data);
            }
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['code' => 'Этот код уже используется.']);
        }

        return to_route('pro.protocols.index')->with('status', 'Протокол сохранён.');
    }

    public function saveMarketplace(Request $request, ?Marketplace $marketplace = null): RedirectResponse
    {
        $data = $this->validateEntry($request, 'marketplaces', $marketplace === null, [
            'short_title' => ['nullable', 'string', 'max:120'],
            'domains' => ['nullable', 'string', 'max:5000'],
        ]);
        $hosts = array_values(array_unique(preg_split('/[\s,]+/', strtolower($data['domains'] ?? ''), -1, PREG_SPLIT_NO_EMPTY)));
        unset($data['domains']);

        Validator::make(['domains' => $hosts], [
            'domains.*' => ['max:253', 'regex:/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z][a-z0-9-]{0,61}[a-z0-9]$/D',
                Rule::unique('marketplace_domains', 'host')->where(fn ($query) => $query->where('marketplace_code', '!=', $marketplace?->code ?? ''))],
        ], [
            'domains.*.max' => 'Домен не должен быть длиннее 253 символов.',
            'domains.*.regex' => 'Укажите домены без протокола, порта и пути.',
            'domains.*.unique' => 'Один из доменов уже привязан к другой площадке.',
        ])->validate();

        try {
            DB::transaction(function () use ($marketplace, $data, $hosts) {
                if ($marketplace) {
                    $marketplace = Marketplace::lockForUpdate()->findOrFail($marketplace->code);
                    $marketplace->update($data);
                } else {
                    $marketplace = Marketplace::create($data);
                }

                $existing = $marketplace->domains()->pluck('host')->all();
                $marketplace->domains()->whereIn('host', array_diff($existing, $hosts))->delete();
                $marketplace->domains()->createMany(array_map(fn ($host) => ['host' => $host], array_diff($hosts, $existing)));
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['domains' => 'Код или домен уже используется.']);
        }

        app()->forgetInstance(MarketplaceDirectory::class);

        return to_route('pro.marketplace-directory.index')->with('status', 'Маркетплейс сохранён.');
    }

    private function validateEntry(Request $request, string $table, bool $creating, array $rules = []): array
    {
        if ($creating) {
            $rules['code'] = ['required', 'string', 'max:16', 'regex:/^[a-z][a-z0-9_]*$/D', Rule::unique($table)];
        }

        return $request->validate($rules + [
            'title' => ['required', 'string', 'max:120'],
            'logo' => ['nullable', Rule::in($this->logos())],
        ], [
            'code.required' => 'Укажите код.',
            'code.max' => 'Код не должен быть длиннее 16 символов.',
            'code.regex' => 'Начните код со строчной латинской буквы. Можно использовать латинские буквы нижнего регистра, цифры и подчёркивания.',
            'code.unique' => 'Этот код уже используется.',
            'title.required' => 'Укажите название.',
            'title.max' => 'Название не должно быть длиннее 120 символов.',
            'short_title.max' => 'Короткое название не должно быть длиннее 120 символов.',
            'logo.in' => 'Выберите логотип из списка.',
            'domains.max' => 'Список доменов слишком длинный.',
        ]);
    }

    private function logos(): array
    {
        return array_map('basename', glob(public_path('logos/*.svg')) ?: []);
    }
}
