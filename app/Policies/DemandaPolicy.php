<?php

namespace App\Policies;

use App\Models\Demanda;
use App\Models\User;

class DemandaPolicy
{
    /** A instituição dona da demanda. */
    public function verComoInstituicao(User $user, Demanda $demanda): bool
    {
        return $user->isInstituicao() && $demanda->instituicao_id === $user->instituicao_id;
    }

    /** O professor responsável pela demanda (candidaturas e milestones). */
    public function orientar(User $user, Demanda $demanda): bool
    {
        return $user->isProfessor() && $demanda->professor_id === $user->id;
    }
}
