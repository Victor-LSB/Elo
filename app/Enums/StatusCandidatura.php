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

    /** Nome legível do status, para exibir nas telas. */
    public function rotulo(): string
    {
        return match ($this) {
            self::Pendente => 'pendente',
            self::Aprovada => 'aprovada',
            self::Rejeitada => 'rejeitada',
            self::RejeitadaAutomatica => 'rejeitada automaticamente',
        };
    }

    /** Nome legível a partir do valor gravado no banco (ou o próprio valor, se desconhecido). */
    public static function rotuloDe(?string $valor): string
    {
        return $valor === null ? '—' : (self::tryFrom($valor)?->rotulo() ?? $valor);
    }
}
