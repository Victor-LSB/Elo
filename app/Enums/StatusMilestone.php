<?php

namespace App\Enums;

/** Status possíveis de um milestone (coluna milestones.status). */
enum StatusMilestone: string
{
    case NaoIniciado = 'nao_iniciado';
    case EmAndamento = 'em_andamento';
    case EmRisco = 'em_risco';
    case AguardandoValidacao = 'aguardando_validacao';
    case Concluido = 'concluido';
    case Abandonado = 'abandonado';

    /** Status em que o grupo pode enviar (ou reenviar) a entrega. */
    public static function aceitamEntrega(): array
    {
        return [self::EmAndamento->value, self::EmRisco->value];
    }

    /** Nome legível do status, para exibir nas telas. */
    public function rotulo(): string
    {
        return match ($this) {
            self::NaoIniciado => 'não iniciado',
            self::EmAndamento => 'em andamento',
            self::EmRisco => 'em risco',
            self::AguardandoValidacao => 'aguardando validação',
            self::Concluido => 'concluído',
            self::Abandonado => 'abandonado',
        };
    }

    /** Nome legível a partir do valor gravado no banco (ou o próprio valor, se desconhecido). */
    public static function rotuloDe(?string $valor): string
    {
        return $valor === null ? '—' : (self::tryFrom($valor)?->rotulo() ?? $valor);
    }
}
