<?php

namespace App\Policies;

use App\Models\Milestone;
use App\Models\User;

class MilestonePolicy
{
    /** Membro do grupo atualmente responsável pela demanda. */
    public function enviarEntrega(User $user, Milestone $milestone): bool
    {
        return $user->isEstudante()
            && ($milestone->demanda->grupoAtivo()?->membros->contains($user->id) ?? false);
    }

    public function validarComoProfessor(User $user, Milestone $milestone): bool
    {
        return $user->isProfessor() && $milestone->demanda->professor_id === $user->id;
    }

    public function validarComoInstituicao(User $user, Milestone $milestone): bool
    {
        return $user->isInstituicao() && $milestone->demanda->instituicao_id === $user->instituicao_id;
    }

    /**
     * Baixar o arquivo de entrega: professor da demanda, instituição dona,
     * membro do grupo ativo, admin ou coordenação.
     */
    public function verEntrega(User $user, Milestone $milestone): bool
    {
        return match ($user->papel) {
            'professor' => $this->validarComoProfessor($user, $milestone),
            'instituicao' => $this->validarComoInstituicao($user, $milestone),
            'estudante' => $this->enviarEntrega($user, $milestone),
            'admin', 'coordenacao' => true,
            default => false,
        };
    }
}
