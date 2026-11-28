<?php

namespace App\Nutrition;

/**
 * Platillos de la cocina de Mérida, Yucatán (y básicos de la dieta mexicana) armados SOLO con alimentos
 * del catálogo SMAE de NutriIA. Cada platillo es una plantilla de "ranuras": cada ranura pertenece a un
 * subgrupo del SMAE y lista los alimentos que pueden ocuparla. El generador de menús usa las cantidades
 * del plan (equivalentes) para esas ranuras, así que el platillo nunca cambia lo que el nutriólogo indicó.
 *
 * Tiempos de comida: 0 desayuno · 1 colación · 2 comida · 3 cena.
 */
class DishCatalog
{
    /** Alimentos preferidos para acompañar, por subgrupo (se rotan entre los tiempos de comida). */
    public const SIDES = [
        'VER' => ['Jitomate bola', 'Pepino con cáscara rebanado', 'Jícama picada', 'Zanahoria picada cruda', 'Chayote cocido picado', 'Nopal cocido', 'Brócoli cocido', 'Lechuga'],
        'FRU' => ['Papaya picada', 'Melón picado', 'Piña picada', 'Sandía picada', 'Naranja', 'Mandarina', 'Chicozapote', 'Plátano', 'Mango ataúlfo', 'Manzana', 'Pitahaya', 'Mamey'],
        'CER_SG' => ['Tortilla de maíz', 'Pan tostado', 'Arroz cocido', 'Tostada de maíz horneada', 'Camote cocido'],
        'LEG' => ['Frijol cocido', 'Frijoles refritos', 'Ibes cocidos', 'Lenteja cocida'],
        'AOA_MB' => ['Pechuga de pollo sin piel cocida', 'Filete de pescado', 'Cazón', 'Mero crudo fileteado', 'Clara de huevo'],
        'AOA_B' => ['Pavo', 'Queso panela', 'Lomo de cerdo', 'Pierna de pollo sin piel cruda', 'Queso fresco'],
        'AOA_M' => ['Huevo entero fresco', 'Huevo entero cocido'],
        'LEC_D' => ['Leche descremada', 'Yogur light', 'Bebida de soya'],
        'ACE_SP' => ['Aguacate hass', 'Aceite de oliva', 'Aceite vegetal'],
        'ACE_CP' => ['Pepita de calabaza limpia', 'Cacahuate', 'Nuez', 'Almendra'],
    ];

    /** @return array<int, array{name: string, meals: array<int, int>, region: string, slots: array}> */
    public static function dishes(): array
    {
        $slot = fn (array $options, bool $optional = false) => ['options' => $options, 'optional' => $optional];

        $tortilla = $slot(['CER_SG' => ['Tortilla de maíz']]);
        $frijolRefrito = fn (bool $opt = true) => $slot(['LEG' => ['Frijoles refritos']], $opt);
        $pollo = ['AOA_B' => ['Muslo de pollo crudo sin piel', 'Pierna de pollo sin piel cruda'], 'AOA_MB' => ['Pechuga de pollo sin piel cocida']];
        $cerdo = ['AOA_B' => ['Lomo de cerdo']];
        $pescado = ['AOA_MB' => ['Mero crudo fileteado', 'Cazón', 'Filete de pescado']];

        return [
            // ───────── Desayunos ─────────
            ['name' => 'Huevos motuleños ligeros', 'meals' => [0], 'region' => 'yucateco', 'slots' => [
                $tortilla, $slot(['AOA_M' => ['Huevo entero fresco']]), $frijolRefrito(), $slot(['VER' => ['Jitomate bola']], true),
                $slot(['ACE_SP' => ['Aceite vegetal']], true),
            ]],
            ['name' => 'Panuchos de pavo con frijol', 'meals' => [0, 3], 'region' => 'yucateco', 'slots' => [
                $tortilla, $slot(['AOA_B' => ['Pavo'], 'AOA_MB' => ['Pechuga de pavo']]), $frijolRefrito(),
                $slot(['VER' => ['Lechuga', 'Jitomate bola']], true), $slot(['ACE_SP' => ['Aguacate hass']], true),
            ]],
            ['name' => 'Tacos de queso panela con frijol y pico de gallo', 'meals' => [0, 3], 'region' => 'general', 'slots' => [
                $tortilla, $slot(['AOA_B' => ['Queso panela', 'Queso fresco']]), $frijolRefrito(),
                $slot(['VER' => ['Jitomate bola', 'Cebolla blanca rebanada']], true),
            ]],
            ['name' => 'Huevo revuelto con jitomate y tortillas', 'meals' => [0], 'region' => 'general', 'slots' => [
                $tortilla, $slot(['AOA_M' => ['Huevo entero fresco']]), $slot(['VER' => ['Jitomate bola']], true),
            ]],
            ['name' => 'Avena con leche y papaya', 'meals' => [0], 'region' => 'yucateco', 'slots' => [
                $slot(['CER_SG' => ['Avena en hojuelas']]), $slot(['LEC_D' => ['Leche descremada']]), $slot(['FRU' => ['Papaya picada']]),
            ]],
            ['name' => 'Licuado de papaya con leche', 'meals' => [0, 1], 'region' => 'yucateco', 'slots' => [
                $slot(['FRU' => ['Papaya picada']]), $slot(['LEC_D' => ['Leche descremada', 'Bebida de soya']]),
            ]],
            ['name' => 'Sándwich de pavo con jitomate y lechuga', 'meals' => [0, 3], 'region' => 'general', 'slots' => [
                $slot(['CER_SG' => ['Pan de caja integral']]), $slot(['AOA_B' => ['Jamón de pavo']]),
                $slot(['VER' => ['Jitomate bola', 'Lechuga']], true), $slot(['ACE_SP' => ['Aguacate hass']], true),
            ]],
            ['name' => 'Tostadas de frijol con aguacate', 'meals' => [0, 1, 3], 'region' => 'general', 'slots' => [
                $slot(['CER_SG' => ['Tostada de maíz horneada']]), $frijolRefrito(false), $slot(['ACE_SP' => ['Aguacate hass']], true),
                $slot(['VER' => ['Jitomate bola']], true),
            ]],

            // ───────── Comidas ─────────
            ['name' => 'Pollo pibil con arroz y cebolla curtida', 'meals' => [2], 'region' => 'yucateco', 'slots' => [
                $slot($pollo), $slot(['CER_SG' => ['Arroz cocido', 'Tortilla de maíz']]),
                $slot(['VER' => ['Cebolla blanca rebanada', 'Jitomate bola']], true), $slot(['LEG' => ['Frijol cocido']], true),
            ]],
            ['name' => 'Cochinita pibil de lomo con tortillas', 'meals' => [2], 'region' => 'yucateco', 'slots' => [
                $slot($cerdo), $tortilla, $slot(['VER' => ['Cebolla blanca rebanada']], true), $slot(['LEG' => ['Frijol cocido']], true),
            ]],
            ['name' => 'Poc chuc de lomo con frijol y verduras', 'meals' => [2], 'region' => 'yucateco', 'slots' => [
                $slot($cerdo), $slot(['CER_SG' => ['Tortilla de maíz', 'Arroz cocido']]), $slot(['LEG' => ['Frijol cocido']], true),
                $slot(['VER' => ['Cebolla blanca rebanada', 'Jitomate bola']], true),
            ]],
            ['name' => 'Frijol con puerco (versión ligera)', 'meals' => [2], 'region' => 'yucateco', 'slots' => [
                $slot(['LEG' => ['Frijol cocido']]), $slot($cerdo), $slot(['VER' => ['Rábano crudo rebanado', 'Cebolla blanca rebanada']], true),
                $slot(['CER_SG' => ['Arroz cocido']], true),
            ]],
            ['name' => 'Pescado en tikin xic', 'meals' => [2, 3], 'region' => 'yucateco', 'slots' => [
                $slot($pescado), $slot(['VER' => ['Jitomate bola', 'Cebolla blanca rebanada']], true),
                $slot(['CER_SG' => ['Arroz cocido', 'Tortilla de maíz']], true), $slot(['ACE_SP' => ['Aceite de oliva']], true),
            ]],
            ['name' => 'Sopa de lima con pollo', 'meals' => [2, 3], 'region' => 'yucateco', 'slots' => [
                $slot($pollo), $slot(['VER' => ['Cebolla blanca rebanada', 'Jitomate bola']], true),
                $slot(['CER_SG' => ['Tostada de maíz horneada', 'Tortilla de maíz']], true), $slot(['ACE_SP' => ['Aguacate hass']], true),
            ]],
            ['name' => 'Papadzules con huevo', 'meals' => [2, 3], 'region' => 'yucateco', 'slots' => [
                $tortilla, $slot(['AOA_M' => ['Huevo entero cocido']]), $slot(['ACE_CP' => ['Pepita de calabaza limpia']], true),
                $slot(['VER' => ['Jitomate bola']], true),
            ]],
            ['name' => 'Ibes guisados con chayote', 'meals' => [2, 3], 'region' => 'yucateco', 'slots' => [
                $slot(['LEG' => ['Ibes cocidos']]), $slot(['VER' => ['Chayote cocido picado']], true), $tortilla,
            ]],
            ['name' => 'Tacos de tofu al achiote', 'meals' => [2, 3], 'region' => 'yucateco', 'slots' => [
                $slot(['AOA_B' => ['Tofu firme']]), $tortilla, $slot(['VER' => ['Cebolla blanca rebanada']], true), $slot(['LEG' => ['Frijol cocido']], true),
            ]],
            ['name' => 'Bistec de res a la plancha con arroz integral', 'meals' => [2], 'region' => 'general', 'slots' => [
                $slot(['AOA_MB' => ['Bistec de res']]), $slot(['CER_SG' => ['Arroz integral cocido']]),
                $slot(['VER' => ['Brócoli cocido', 'Zanahoria picada cruda']], true),
            ]],
            ['name' => 'Lentejas guisadas con verduras', 'meals' => [2, 3], 'region' => 'general', 'slots' => [
                $slot(['LEG' => ['Lenteja cocida']]), $slot(['VER' => ['Calabacita alargada cruda', 'Zanahoria picada cruda']], true),
                $slot(['CER_SG' => ['Arroz integral cocido']], true),
            ]],

            // ───────── Cenas ─────────
            ['name' => 'Salbutes de pollo con lechuga y jitomate', 'meals' => [3], 'region' => 'yucateco', 'slots' => [
                $tortilla, $slot($pollo), $slot(['VER' => ['Lechuga', 'Jitomate bola']], true), $slot(['ACE_SP' => ['Aguacate hass']], true),
            ]],
            ['name' => 'Tacos de cazón con col y jitomate', 'meals' => [2, 3], 'region' => 'yucateco', 'slots' => [
                $tortilla, $slot(['AOA_MB' => ['Cazón']]), $slot(['VER' => ['Col cruda picada', 'Jitomate bola']], true), $slot(['ACE_SP' => ['Aguacate hass']], true),
            ]],
            ['name' => 'Quesadillas de queso panela con nopales', 'meals' => [3], 'region' => 'general', 'slots' => [
                $tortilla, $slot(['AOA_B' => ['Queso panela']]), $slot(['VER' => ['Nopal cocido']], true),
            ]],
            ['name' => 'Ensalada de atún con jícama y tostadas', 'meals' => [3], 'region' => 'general', 'slots' => [
                $slot(['AOA_MB' => ['Atún en agua drenado']]), $slot(['VER' => ['Jícama picada', 'Pepino con cáscara rebanado', 'Lechuga']]),
                $slot(['CER_SG' => ['Tostada de maíz horneada']], true), $slot(['ACE_SP' => ['Aguacate hass']], true),
            ]],

            // ───────── Colaciones ─────────
            ['name' => 'Papaya con yogur light y limón', 'meals' => [1], 'region' => 'yucateco', 'slots' => [
                $slot(['FRU' => ['Papaya picada']]), $slot(['LEC_D' => ['Yogur light']]),
            ]],
            ['name' => 'Jícama con limón y chile', 'meals' => [1], 'region' => 'yucateco', 'slots' => [
                $slot(['VER' => ['Jícama picada', 'Pepino con cáscara rebanado']]), $slot(['FRU' => ['Naranja', 'Mandarina']], true),
            ]],
            ['name' => 'Fruta regional de temporada: {food}', 'meals' => [1], 'region' => 'yucateco', 'slots' => [
                $slot(['FRU' => ['Chicozapote', 'Mamey', 'Pitahaya', 'Guanábana', 'Nanche agrio']]), $slot(['LEC_D' => ['Yogur light']], true),
            ]],
            ['name' => 'Fruta picada con limón', 'meals' => [1], 'region' => 'general', 'slots' => [
                $slot(['FRU' => ['Melón picado', 'Sandía picada', 'Piña picada', 'Papaya picada']]), $slot(['LEC_D' => ['Yogur light']], true),
            ]],
            ['name' => 'Tostadas horneadas con frijol y pepino', 'meals' => [1], 'region' => 'general', 'slots' => [
                $slot(['CER_SG' => ['Tostada de maíz horneada']]), $frijolRefrito(false), $slot(['VER' => ['Pepino con cáscara rebanado']], true),
            ]],
            ['name' => 'Galletas Marías con leche descremada', 'meals' => [1], 'region' => 'general', 'slots' => [
                $slot(['CER_SG' => ['Galletas Marías']]), $slot(['LEC_D' => ['Leche descremada']]),
            ]],
            ['name' => 'Fruta con pepitas de calabaza', 'meals' => [1], 'region' => 'yucateco', 'slots' => [
                $slot(['FRU' => ['Papaya picada', 'Melón picado', 'Piña picada']]), $slot(['ACE_CP' => ['Pepita de calabaza limpia']]),
            ]],
        ];
    }
}
