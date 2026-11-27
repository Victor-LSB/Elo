<?php

namespace App\Models;

use App\Enums\StatusCandidatura;
use App\Enums\StatusDemanda;
use App\Enums\StatusMilestone;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Demanda extends Model
{
    protected $fillable = [
        'instituicao_id', 'departamento_id', 'professor_id',
        'titulo', 'descricao', 'area_sugerida',
        'nivel_estimado', 'nivel_complexidade',
        'horas_min', 'horas_max', 'status',
        'prazo_candidatura_dias', 'data_abertura_candidatura', 'alerta_parada_em',
    ];

    protected function casts(): array
    {
        return [
            'data_abertura_candidatura' => 'datetime',
            'alerta_parada_em' => 'datetime',
        ];
    }

    // ---------- Relações ----------

    public function instituicao(): BelongsTo
    {
        return $this->belongsTo(Instituicao::class);
    }

    public function departamento(): BelongsTo
    {
        return $this->belongsTo(Departamento::class);
    }

    public function professor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'professor_id');
    }

    public function checklistEtico(): HasOne
    {
        return $this->hasOne(ChecklistEtico::class);
    }

    public function candidaturas(): HasMany
    {
        return $this->hasMany(Candidatura::class);
    }

    public function candidaturaAprovada(): HasOne
    {
        return $this->hasOne(Candidatura::class)->where('status', StatusCandidatura::Aprovada->value);
    }

    public function grupoAtivo(): ?Grupo
    {
        return $this->candidaturaAprovada?->grupo;
    }

    public function milestones(): HasMany
    {
        return $this->hasMany(Milestone::class)->orderBy('ordem');
    }

    public function certificados(): HasMany
    {
        return $this->hasMany(Certificado::class);
    }

    public function creditos(): HasManyThrough
    {
        return $this->hasManyThrough(CreditoHora::class, Milestone::class);
    }

    // ---------- Triagem (RF-02.2) ----------

    /**
     * Aplica a decisão de triagem da coordenação. Se o checklist ético
     * sinalizar substituição de serviço profissional, a demanda vai para
     * revisão adicional em vez de abrir direto para candidatura (RF-06.2).
     */
    public function aplicarTriagem(array $dados, bool $checklistSinalizado): void
    {
        $this->fill([
            'nivel_complexidade' => $dados['nivel_complexidade'],
            'departamento_id' => $dados['departamento_id'],
            'professor_id' => $dados['professor_id'],
            'horas_min' => $dados['horas_min'],
            'horas_max' => $dados['horas_max'],
            'prazo_candidatura_dias' => $dados['prazo_candidatura_dias']
                ?? (int) Configuracao::get('prazo_candidatura_dias'),
        ]);

        if ($checklistSinalizado) {
            $this->status = StatusDemanda::EmRevisaoAdicional->value;
        } else {
            $this->status = StatusDemanda::AbertaCandidatura->value;
            $this->data_abertura_candidatura = now();
            $this->alerta_parada_em = null;
        }

        $this->save();

        // Nível 3 exige milestones definidos na aprovação (RF-04.1) — ficam
        // a cargo do professor na aprovação da candidatura.
    }

    public function emTriagem(): bool
    {
        return in_array($this->status, StatusDemanda::emTriagem(), true);
    }

    public function aceitaCandidatura(): bool
    {
        return in_array($this->status, StatusDemanda::aceitamCandidatura(), true);
    }

    /** Dias desde que a demanda abriu (ou reabriu) para candidatura. */
    public function diasAbertaParaCandidatura(): int
    {
        if (! $this->data_abertura_candidatura) {
            return 0;
        }

        return (int) $this->data_abertura_candidatura->diffInDays(now());
    }

    /** O prazo de candidatura definido na triagem (em dias úteis) já passou. */
    public function prazoCandidaturaVencido(): bool
    {
        if (! $this->data_abertura_candidatura || ! $this->prazo_candidatura_dias) {
            return false;
        }

        return (int) $this->data_abertura_candidatura->diffInWeekdays(now()) >= $this->prazo_candidatura_dias;
    }

    /**
     * RF-03.4: demanda aberta sem nenhuma candidatura há pelo menos
     * "dias_ate_marcar_parada" dias (parâmetro do admin).
     */
    public function estaParada(): bool
    {
        if (! $this->aceitaCandidatura() || ! $this->data_abertura_candidatura) {
            return false;
        }

        $limite = (int) Configuracao::get('dias_ate_marcar_parada');

        return $this->diasAbertaParaCandidatura() >= $limite
            && ! $this->candidaturas()
                ->where('created_at', '>=', $this->data_abertura_candidatura)
                ->exists();
    }

    public function isNivel3(): bool
    {
        return (int) $this->nivel_complexidade === 3;
    }

    /**
     * RF-05.4/05.5: quando todos os milestones restantes estiverem
     * concluídos, marca a demanda como concluída e emite os certificados.
     */
    public function verificarConclusaoEEmitirCertificados(): void
    {
        $pendentes = $this->milestones()
            ->whereNotIn('status', [StatusMilestone::Concluido->value, StatusMilestone::Abandonado->value])
            ->exists();

        if ($pendentes || ! $this->milestones()->where('status', StatusMilestone::Concluido->value)->exists()) {
            return;
        }

        $statusAnterior = $this->status;
        $this->update(['status' => StatusDemanda::Concluida->value]);
        Auditoria::registrar($this, $statusAnterior, StatusDemanda::Concluida->value);

        $this->emitirCertificados();
    }

    /**
     * Emite (ou atualiza) um certificado para cada estudante com horas
     * creditadas nesta demanda — inclusive quem saiu do grupo no meio ou
     * pertencia a um grupo substituído numa reabertura. Com $estudanteIds,
     * restringe a esses estudantes.
     */
    public function emitirCertificados(?array $estudanteIds = null): void
    {
        $horasPorEstudante = CreditoHora::query()
            ->whereIn('milestone_id', $this->milestones()->select('id'))
            ->when($estudanteIds !== null, fn ($q) => $q->whereIn('estudante_id', $estudanteIds))
            ->selectRaw('estudante_id, SUM(horas) as total')
            ->groupBy('estudante_id')
            ->pluck('total', 'estudante_id');

        foreach ($horasPorEstudante as $estudanteId => $total) {
            $certificado = Certificado::firstOrNew(['estudante_id' => $estudanteId, 'demanda_id' => $this->id]);
            $certificado->horas_totais = (int) $total;
            $certificado->data_emissao ??= now();
            $certificado->save();
        }
    }
}
