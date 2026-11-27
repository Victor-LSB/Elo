<?php

namespace App\Enums;

/** Status possíveis de uma candidatura (coluna candidaturas.status). */
enum StatusCandidatura: string
{
    case Pendente = 'pendente';
    case Aprovada = 'aprovada';
    case Rejeitada = 'rejeitada';
    case RejeitadaAutomatica = 'rejeitada_automatica';

    /** Status de candidaturas já respondidas. */
    public static function respondidas(): array
    {
        return [self::Aprovada->value, self::Rejeitada->value, self::RejeitadaAutomatica->value];
    }
}
