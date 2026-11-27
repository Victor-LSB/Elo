<?php

namespace App\Models;

use App\Enums\StatusMilestone;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\Storage;

class Milestone extends Model
{
    protected $fillable = [
        'demanda_id', 'ordem', 'titulo', 'descricao', 'horas_creditadas',
        'prazo', 'status', 'entrega_path', 'data_entrega', 'data_conclusao',
        'em_risco_desde', 'alerta_risco_prolongado_em',
    ];

    protected function casts(): array
    {
        return [
            'prazo' => 'date',
            'data_entrega' => 'datetime',
            'data_conclusao' => 'datetime',
            'em_risco_desde' => 'datetime',
            'alerta_risco_prolongado_em' => 'datetime',
        ];
    }

    public function demanda(): BelongsTo
    {
        return $this->belongsTo(Demanda::class);
    }

    public function validacao(): HasOne
    {
        return $this->hasOne(Validacao::class);
    }

    public function creditos(): HasMany
    {
        return $this->hasMany(CreditoHora::class);
    }

    public function aceitaEntrega(): bool
    {
        return in_array($this->status, StatusMilestone::aceitamEntrega(), true);
    }

    public function aguardandoValidacao(): bool
    {
        return $this->status === StatusMilestone::AguardandoValidacao->value;
    }

    /**
     * RF-04.3: marca como "em risco" se o prazo venceu há mais de
     * $toleranciaDias sem entrega. Chamado pelo job agendado.
     */
    public function marcarEmRiscoSeVencido(int $toleranciaDias = 0): bool
    {
        if ($this->status !== StatusMilestone::EmAndamento->value) {
            return false;
        }

        if (! $this->prazo->copy()->endOfDay()->addDays($toleranciaDias)->isPast()) {
            return false;
        }

        $this->update([
            'status' => StatusMilestone::EmRisco->value,
            'em_risco_desde' => now(),
            'alerta_risco_prolongado_em' => null,
        ]);

        return true;
    }

    /** Dias desde que o milestone entrou em risco (para exibição). */
    public function diasEmRisco(): int
    {
        return (int) ($this->em_risco_desde ?? $this->updated_at)->diffInDays(now());
    }

    /**
     * Grupo anexa a entrega. Uma entrega nova invalida aprovações dadas a
     * uma entrega anterior — professor e instituição precisam olhar de novo.
     */
    public function registrarEntrega(string $path): void
    {
        $anterior = $this->entrega_path;

        $this->update([
            'entrega_path' => $path,
            'data_entrega' => now(),
            'status' => StatusMilestone::AguardandoValidacao->value,
            'em_risco_desde' => null,
            'alerta_risco_prolongado_em' => null,
        ]);

        $this->validacao?->zerarAprovacoes();

        if ($anterior && $anterior !== $path) {
            Storage::delete($anterior);
        }
    }

    /**
     * Volta o milestone para o grupo ajustar a entrega, zerando as
     * aprovações já dadas (senão a dupla validação do nível 3 poderia ser
     * concluída com a aprovação dada à versão antiga).
     */
    public function devolverParaAjustes(string $comentario): void
    {
        $this->update(['status' => StatusMilestone::EmAndamento->value]);

        $validacao = $this->validacao ?? Validacao::create(['milestone_id' => $this->id]);
        $validacao->zerarAprovacoes();
        $validacao->update(['comentario' => $comentario]);
    }

    /**
     * RF-05.3: nível 3 precisa de aprovação do professor E da instituição
     * antes de creditar horas. Níveis 1/2 usam apenas um validador.
     */
    public function podeSerConcluido(): bool
    {
        $v = $this->validacao;
        if (! $v) {
            return false;
        }

        if ($this->demanda->isNivel3()) {
            return $v->professor_aprovou && $v->instituicao_aprovou;
        }

        return $v->professor_aprovou || $v->instituicao_aprovou;
    }

    /**
     * Marca o milestone como concluído, credita as horas a cada membro
     * atual do grupo, libera o próximo milestone e, se for o último,
     * conclui a demanda.
     */
    public function concluirECreditarHoras(): void
    {
        $this->update([
            'status' => StatusMilestone::Concluido->value,
            'data_conclusao' => now(),
            'em_risco_desde' => null,
            'alerta_risco_prolongado_em' => null,
        ]);

        $grupo = $this->demanda->grupoAtivo();
        foreach ($grupo?->membros ?? [] as $estudante) {
            CreditoHora::firstOrCreate(
                ['milestone_id' => $this->id, 'estudante_id' => $estudante->id],
                ['grupo_id' => $grupo->id, 'horas' => $this->horas_creditadas],
            );
        }

        $proximo = $this->demanda->milestones()
            ->where('ordem', '>', $this->ordem)
            ->where('status', StatusMilestone::NaoIniciado->value)
            ->first();

        $proximo?->update(['status' => StatusMilestone::EmAndamento->value]);

        $this->demanda->verificarConclusaoEEmitirCertificados();
    }

    /** Volta o milestone ao estado inicial (usado na reabertura para outro grupo). */
    public function reiniciar(): void
    {
        if ($this->entrega_path) {
            Storage::delete($this->entrega_path);
        }

        $this->validacao?->delete();

        $this->update([
            'status' => StatusMilestone::NaoIniciado->value,
            'entrega_path' => null,
            'data_entrega' => null,
            'em_risco_desde' => null,
            'alerta_risco_prolongado_em' => null,
        ]);
    }
}
