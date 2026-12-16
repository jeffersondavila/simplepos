<?php

final class PreciosActualizados extends DomainException
{
    private array $precios;
    private array $preciosCaja;

    public function __construct(array $precios, array $preciosCaja = [])
    {
        parent::__construct('Cambió el precio de uno o más artículos. Revisa el total actualizado antes de guardar.');
        $this->precios = $precios;
        $this->preciosCaja = $preciosCaja;
    }

    public function precios(): array
    {
        return $this->precios;
    }

    public function preciosCaja(): array
    {
        return $this->preciosCaja;
    }
}
