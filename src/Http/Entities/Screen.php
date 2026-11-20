<?php

namespace Chikara\Http\Entities;

use Chikara\Form\Field;
use Chikara\Http\Lists\Engine;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\FormRequest;

interface Screen
{
    public static function slug(): string;

    /**
     * @return class-string<Model>
     */
    public static function model(): string;

    /**
     * @return class-string<Engine>
     */
    public static function listing(): string;

    public static function permission(): ?string;

    /**
     * @return class-string<FormRequest>|null
     */
    public static function formRequest(): ?string;

    /**
     * Operazioni consentite. `null` le consente tutte.
     *
     * @return list<string>|null
     */
    public static function operations(): ?array;

    public function singular(): string;

    public function plural(): string;

    /**
     * @return list<Field>
     */
    public function fields(): array;

    public function layout(): ?string;
}
