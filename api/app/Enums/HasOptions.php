<?php

namespace App\Enums;

/**
 * Para os enums que aparecem num formulário: a lista de opções (valor + texto em português)
 * sai daqui, e o front a busca em GET /api/options. Assim a lista existe num lugar só.
 */
trait HasOptions
{
    abstract public function label(): string;

    /** @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(fn (self $c) => ['value' => $c->value, 'label' => $c->label()], self::cases());
    }
}
