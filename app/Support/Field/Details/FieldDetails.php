<?php

namespace App\Support\Field\Details;

/**
 * Champs de `details` propres à un type de demande de terrain. Les liens (`parking_uuid`, `bsc_uuid`, `dut_uuid`,
 * `convoy_uuid`) sont contrôlés par App\Support\Field\FieldRequestFields.
 */
interface FieldDetails
{
    /**
     * Formats des champs, sans `sometimes` ni `nullable` (ajoutés pour un brouillon).
     *
     * @return array<string, list<mixed>> clé de `details` => règles
     */
    public function rules(): array;

    /** @return list<string> clés de `details` exigées à l'envoi, en plus de `requested_for` */
    public function required(): array;
}
