<?php

namespace App\Exceptions;

use DomainException;

/**
 * Venda com itens acima do disponível (mas dentro do físico): exige confirmação do usuário.
 */
class OverAvailableConfirmationRequired extends DomainException
{
    /**
     * @param  array<int, array{floor_id: int, code: string, description: string, requested: string, available: string, physical: string}>  $items
     */
    public function __construct(public readonly array $items)
    {
        parent::__construct('Há itens acima do estoque disponível. Confirme para prosseguir com a venda.');
    }
}