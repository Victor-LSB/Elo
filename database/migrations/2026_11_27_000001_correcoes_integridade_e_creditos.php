<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * - grupo_membros.estudante_id único: a regra "um grupo por estudante"
 *   passa a ser garantida pelo banco, não só pelo código.
 * - milestones.em_risco_desde / alerta_risco_prolongado_em e
 *   demandas.alerta_parada_em: o job agendado sabe desde quando o risco
 *   existe e não repete o mesmo alerta todo dia.
 * - creditos_horas: horas creditadas a cada estudante por milestone
 *   concluído. Quem sai do grupo ou é substituído numa reabertura mantém
 *   as horas do que já fez; quem entra depois só recebe o que ajudou a
 *   concluir.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('grupo_membros', function (Blueprint $table) {
            $table->unique('estudante_id');
        });

        Schema::table('milestones', function (Blueprint $table) {
            $table->timestamp('em_risco_desde')->nullable();
            $table->timestamp('alerta_risco_prolongado_em')->nullable();
        });

        Schema::table('demandas', function (Blueprint $table) {
            $table->timestamp('alerta_parada_em')->nullable();
        });

        Schema::create('creditos_horas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('milestone_id')->constrained('milestones')->cascadeOnDelete();
            $table->foreignId('estudante_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('grupo_id')->nullable()->constrained('grupos')->nullOnDelete();
            $table->unsignedSmallInteger('horas');
            $table->timestamps();

            $table->unique(['milestone_id', 'estudante_id']);
        });

        $this->preencherCreditosExistentes();
    }

    /**
     * Milestones concluídos antes desta migration: credita as horas aos
     * membros atuais do grupo aprovado (era assim que o certificado seria
     * calculado antes), para que demandas em andamento não percam horas.
     */
    private function preencherCreditosExistentes(): void
    {
        $agora = now();

        DB::table('milestones')
            ->join('candidaturas', function ($join) {
                $join->on('candidaturas.demanda_id', '=', 'milestones.demanda_id')
                    ->where('candidaturas.status', '=', 'aprovada');
            })
            ->join('grupo_membros', 'grupo_membros.grupo_id', '=', 'candidaturas.grupo_id')
            ->where('milestones.status', 'concluido')
            ->select('milestones.id as milestone_id', 'grupo_membros.estudante_id', 'candidaturas.grupo_id', 'milestones.horas_creditadas')
            ->orderBy('milestones.id')
            ->chunk(500, function ($linhas) use ($agora) {
                DB::table('creditos_horas')->insertOrIgnore($linhas->map(fn ($l) => [
                    'milestone_id' => $l->milestone_id,
                    'estudante_id' => $l->estudante_id,
                    'grupo_id' => $l->grupo_id,
                    'horas' => $l->horas_creditadas,
                    'created_at' => $agora,
                    'updated_at' => $agora,
                ])->all());
            });

        DB::table('milestones')->where('status', 'em_risco')->update(['em_risco_desde' => DB::raw('updated_at')]);
    }

    public function down(): void
    {
        Schema::dropIfExists('creditos_horas');

        Schema::table('demandas', function (Blueprint $table) {
            $table->dropColumn('alerta_parada_em');
        });

        Schema::table('milestones', function (Blueprint $table) {
            $table->dropColumn(['em_risco_desde', 'alerta_risco_prolongado_em']);
        });

        Schema::table('grupo_membros', function (Blueprint $table) {
            $table->dropUnique(['estudante_id']);
        });
    }
};
