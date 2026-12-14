<?php

final class PreciosActualizados extends DomainException
{
    private array $precios;

    public function __construct(array $precios)
    {
        parent::__construct('Cambió el precio de uno o más artículos. Revisa el total actualizado antes de guardar.');
        $this->precios = $precios;
    }

    public function precios(): array
    {
        return $this->precios;
    }
}
