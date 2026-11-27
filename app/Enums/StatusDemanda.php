<?php

namespace App\Enums;

/**
 * Status possíveis de uma demanda. Os valores batem com o enum da coluna
 * demandas.status — use sempre ->value ao gravar/consultar.
 */
enum StatusDemanda: string
{
    case PendenteTriagem = 'pendente_triagem';
    case EmRevisaoAdicional = 'em_revisao_adicional';
    case AbertaCandidatura = 'aberta_candidatura';
    case EmExecucao = 'em_execucao';
    case Concluida = 'concluida';
    case Abandonada = 'abandonada';
    case Reaberta = 'reaberta';
    case Recusada = 'recusada';

    /** Status em que grupos podem ver a demanda e se candidatar. */
    public static function aceitamCandidatura(): array
    {
        return [self::AbertaCandidatura->value, self::Reaberta->value];
    }

    /** Status que aparecem na fila de triagem da coordenação. */
    public static function emTriagem(): array
    {
        return [self::PendenteTriagem->value, self::EmRevisaoAdicional->value];
    }

    /** Status considerados "ativos" nos painéis. */
    public static function ativas(): array
    {
        return [self::AbertaCandidatura->value, self::EmExecucao->value, self::Reaberta->value];
    }

    /** Nome legível do status, para exibir nas telas. */
    public function rotulo(): string
    {
        return match ($this) {
            self::PendenteTriagem => 'aguardando triagem',
            self::EmRevisaoAdicional => 'em revisão adicional',
            self::AbertaCandidatura => 'aberta para candidatura',
            self::EmExecucao => 'em execução',
            self::Concluida => 'concluída',
            self::Abandonada => 'abandonada',
            self::Reaberta => 'reaberta',
            self::Recusada => 'recusada',
        };
    }

    /** Nome legível a partir do valor gravado no banco (ou o próprio valor, se desconhecido). */
    public static function rotuloDe(?string $valor): string
    {
        return $valor === null ? '—' : (self::tryFrom($valor)?->rotulo() ?? $valor);
    }
}
