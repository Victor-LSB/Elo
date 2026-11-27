<?php

namespace App\Notifications;

use App\Models\Milestone;

/** RF-07.1: avisa o grupo que o professor pediu ajustes numa entrega. */
class AjustesSolicitados extends NotificacaoConectaExtensao
{
    public function __construct(public Milestone $milestone) {}

    public function titulo(object $notifiable): string
    {
        return 'Ajustes solicitados na entrega';
    }

    public function mensagem(object $notifiable): string
    {
        $comentario = $this->milestone->validacao?->comentario;

        return "O professor pediu ajustes na entrega do milestone \"{$this->milestone->titulo}\""
            ." da demanda \"{$this->milestone->demanda->titulo}\"."
            .($comentario ? " Comentário: {$comentario}" : '')
            .' Envie uma nova versão quando estiver pronta.';
    }

    public function url(object $notifiable): string
    {
        return route('estudante.horas.index', absolute: false);
    }
}
