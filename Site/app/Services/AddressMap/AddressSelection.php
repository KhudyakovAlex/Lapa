<?php

namespace App\Services\AddressMap;

use Illuminate\Validation\ValidationException;
use PDOException;

class AddressSelection
{
    public static function rules(bool $allowManual = false): array
    {
        return [
            'address_key' => [$allowManual ? 'nullable' : 'required', 'string', 'regex:/^[a-z0-9-]{1,64}$/D'],
            'address_version' => [$allowManual ? 'required_with:address_key' : 'required', 'nullable', 'string', 'regex:/^'.Release::VERSION.'$/D'],
            'unit_type' => ['nullable', 'required_with:unit_number', 'in:apartment,office'],
            'unit_number' => ['nullable', 'string', 'max:32'],
            'entrance' => ['nullable', 'string', 'max:20'],
            'floor' => ['nullable', 'string', 'max:16'],
            'intercom' => ['nullable', 'string', 'max:40'],
            'address_note' => ['nullable', 'string', 'max:500'],
        ];
    }

    // Название здания и идентификаторы берём из справочника, а не из подписи в форме.
    public static function resolve(array $data): array
    {
        $version = $data['address_version'];
        try {
            $search = app(Search::class);
            $building = $search->ready($version) ? $search->address($version, $data['address_key']) : null;
        } catch (PDOException $error) {
            report($error);
            throw ValidationException::withMessages(['address_key' => 'База адресов недоступна. Повторите сохранение позже.']);
        }
        if (! $building || blank($building['parts']['number'] ?? null)) {
            throw ValidationException::withMessages(['address_key' => 'Здание не найдено. Выберите его заново из подсказок.']);
        }

        $details = array_intersect_key($building, array_flip(['key', 'version', 'source', 'gar_id', 'parts', 'label', 'precision', 'buildings']));

        return self::withDetails($data, $details);
    }

    public static function manual(array $data): array
    {
        return self::withDetails($data, ['label' => $data['address_label'], 'source' => 'manual']);
    }

    private static function withDetails(array $data, array $details): array
    {
        $label = $details['label'];
        if (filled($data['unit_number'] ?? null)) {
            $details['unit_type'] = $data['unit_type'];
            $details['unit_number'] = $data['unit_number'];
            $label .= ($data['unit_type'] === 'office' ? ', офис ' : ', кв. ').$data['unit_number'];
        }
        if (mb_strlen($label) > 500) {
            throw ValidationException::withMessages(['address_key' => 'Полный адрес длиннее 500 символов.']);
        }
        foreach (['entrance', 'floor', 'intercom', 'address_note'] as $field) {
            if (filled($data[$field] ?? null)) {
                $details[$field] = $data[$field];
            }
        }

        return ['address' => $label, 'address_details' => $details];
    }
}
