<?php

function tiposDocumento(bool $admiteConsumidorFinal = false): array
{
    $tipos = ['DPI' => 'DPI (CUI)', 'NIT' => 'NIT', 'PASAPORTE' => 'Pasaporte'];
    if ($admiteConsumidorFinal) {
        $tipos['CF'] = 'Consumidor final (CF)';
    }
    return $tipos;
}

function cuiSinEspacios(string $numero): ?string
{
    $digitos = str_replace(' ', '', $numero);
    return preg_match('/\A[0-9]{13}\z/', $digitos) ? $digitos : null;
}

function prepararDocumento(string $tipo, string $numero, ?array $actual = null, bool $admiteConsumidorFinal = false): string
{
    if ($actual && $actual['tipodocumento'] === $tipo && $actual['numdocumento'] === $numero) {
        return $numero;
    }

    if (!isset(tiposDocumento($admiteConsumidorFinal)[$tipo])) {
        throw new DomainException('Seleccione un tipo de documento válido.');
    }
    if ($numero === '' || mb_strlen($numero) > 20) {
        throw new DomainException('Ingrese un número de documento de hasta 20 caracteres.');
    }

    if ($tipo === 'DPI') {
        return cuiSinEspacios($numero) ?? throw new DomainException('Ingrese los 13 dígitos del CUI que aparece en el DPI.');
    }
    if ($tipo === 'CF' && strtoupper($numero) !== 'CF') {
        throw new DomainException('Use CF para consumidor final.');
    }
    return $tipo === 'CF' ? 'CF' : $numero;
}
