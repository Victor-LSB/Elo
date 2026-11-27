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
}
