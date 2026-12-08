<?php

namespace Chikara\Http\Entities;

use Chikara\EntityDefinition;
use Chikara\Http\Lists\Engine;
use Illuminate\Database\Eloquent\Model;

/**
 * Identity of one screen. It does not authorize requests and it does not render pages.
 *
 * slug() is the URL segment and the middle of the route names chikara.{slug}.*. model() is the
 * Eloquent class. definition() is the EntityDefinition class, or null when the list is only a
 * hand-written engine. listing() is that engine, or null to use the definition Index. singular()
 * and plural() are the labels. The can*() checks are not declared here; EntityScreen provides
 * them.
 */
interface Screen
{
    /**
     * Return the URL segment of this screen.
     *
     * @return string The slug used in routes and in the default permission names.
     */
    public static function slug(): string;

    /**
     * Return the Eloquent class this screen manages.
     *
     * @return class-string<Model> The model class name.
     */
    public static function model(): string;

    /**
     * Return a hand-written list engine, when this screen does not use the definition Index.
     *
     * @return class-string<Engine>|null The engine class, or null to read the Index from the definition.
     */
    public static function listing(): ?string;

    /**
     * Return the definition class that holds the fields.
     *
     * @return class-string<EntityDefinition>|null The definition class, or null when this screen has no definition.
     */
    public static function definition(): ?string;

    /**
     * Return the singular label.
     *
     * @return string The label used for one record.
     */
    public function singular(): string;

    /**
     * Return the plural label.
     *
     * @return string The label used for the list.
     */
    public function plural(): string;
}
