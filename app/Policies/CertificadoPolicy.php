<?php

namespace App\Policies;

use App\Models\Certificado;
use App\Models\User;

class CertificadoPolicy
{
    public function baixar(User $user, Certificado $certificado): bool
    {
        return $certificado->estudante_id === $user->id;
    }
}
