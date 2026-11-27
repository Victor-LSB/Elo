<?php

namespace App\Policies;

use App\Models\ConviteGrupo;
use App\Models\User;

class ConviteGrupoPolicy
{
    /** Só o estudante convidado aceita ou recusa o convite. */
    public function responder(User $user, ConviteGrupo $convite): bool
    {
        return $convite->estudante_id === $user->id;
    }
}
