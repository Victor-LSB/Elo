<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Horas creditadas a um estudante quando um milestone é concluído
 * (RF-05.4). O certificado de uma demanda soma os créditos do estudante.
 */
class CreditoHora extends Model
{
    protected $table = 'creditos_horas';

    protected $fillable = ['milestone_id', 'estudante_id', 'grupo_id', 'horas'];

    public function milestone(): BelongsTo
    {
        return $this->belongsTo(Milestone::class);
    }

    public function estudante(): BelongsTo
    {
        return $this->belongsTo(User::class, 'estudante_id');
    }

    public function grupo(): BelongsTo
    {
        return $this->belongsTo(Grupo::class);
    }
}
