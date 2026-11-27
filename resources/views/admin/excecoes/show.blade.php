@extends('layouts.dashboard')

@section('titulo', 'Resolver exceção — ConectaExtensão')
@section('sidebar-role', 'Administração')
@section('sidebar-nav')
  @include('partials.sidebar.admin')
@endsection

@push('estilos')
<style>
  .content{ max-width: 760px; }
  .timeline{ margin-top: 4px; }
  .tl-item{ display: flex; gap: 12px; padding: 10px 0; border-bottom: 1px solid var(--border); font-size: 13.5px; }
  .tl-item:last-child{ border-bottom: none; }
  .tl-date{ flex-shrink: 0; width: 64px; color: var(--ink-soft); font-weight: 700; }
  .tl-text{ color: var(--ink); }
  .tl-item.risk .tl-text{ color: #7A2626; }

  .hours-box{
    margin-top: 18px; padding: 14px 16px; background: #E3EDE6; border-radius: 3px;
    display: flex; align-items: center; justify-content: space-between; font-size: 14px; gap: 12px;
  }
  .hours-box .num{ font-family: 'Source Serif 4', serif; font-size: 20px; font-weight: 700; color: #2C4D3A; }

  .radio-pick{ display: flex; flex-direction: column; gap: 10px; margin-top: 6px; }
  .radio-opt{
    border: 1.5px solid var(--border); border-radius: 3px; padding: 14px 16px; cursor: pointer;
    display: flex; gap: 12px; align-items: flex-start;
  }
  .radio-opt.active{ border-color: var(--primary); background: #E3EAF3; }
  .radio-opt input{ margin-top: 3px; accent-color: var(--primary); }
  .radio-opt .opt-title{ font-size: 14.5px; font-weight: 700; color: var(--ink); }
  .radio-opt .opt-desc{ font-size: 13px; color: var(--ink-soft); margin-top: 3px; }
  .form-actions{ margin-top: 22px; display: flex; gap: 12px; }
</style>
@endpush

@section('topbar')
  <a href="{{ route('admin.excecoes.index') }}" class="back">← Exceções</a>
  <h1>Milestone em risco</h1>
  <p class="sub">{{ $milestone->demanda->titulo }} · {{ $milestone->demanda->instituicao->nome }}</p>
@endsection

@section('content')
  @php
    $demanda = $milestone->demanda;
    $horasCreditadas = $demanda->milestones->where('status', 'concluido')->sum('horas_creditadas');
    $rotulo = fn ($status) => \App\Enums\StatusMilestone::rotuloDe($status);

    // Eventos da linha do tempo, de várias fontes, em ordem cronológica.
    $eventos = collect();
    foreach ($demanda->milestones->where('status', 'concluido') as $concluido) {
        $eventos->push(['data' => $concluido->data_conclusao, 'risco' => false,
            'texto' => "Milestone {$concluido->ordem} concluído e validado. {$concluido->horas_creditadas}h creditadas."]);
    }
    $eventos->push(['data' => $milestone->prazo->copy()->endOfDay(), 'risco' => false,
        'texto' => "Prazo de entrega do milestone {$milestone->ordem}."]);
    $auditorias = \App\Models\Auditoria::where('auditavel_type', \App\Models\Milestone::class)
        ->where('auditavel_id', $milestone->id)->get();
    foreach ($auditorias as $auditoria) {
        $eventos->push(['data' => $auditoria->created_at, 'risco' => $auditoria->status_novo === 'em_risco',
            'html' => 'Passou de <strong>'.e($rotulo($auditoria->status_anterior)).'</strong> para <strong>'.e($rotulo($auditoria->status_novo)).'</strong>.'
                .($auditoria->observacao ? ' '.e($auditoria->observacao) : '')]);
    }
    $eventos = $eventos->filter(fn ($e) => $e['data'])->sortBy('data')->values();
  @endphp

  <div class="card">
    <h2>Linha do tempo</h2>
    <div class="timeline">
      @foreach ($eventos as $evento)
        <div class="tl-item {{ $evento['risco'] ? 'risk' : '' }}">
          <div class="tl-date">{{ $evento['data']->format('d/m') }}</div>
          <div class="tl-text">{!! $evento['html'] ?? e($evento['texto']) !!}</div>
        </div>
      @endforeach
      <div class="tl-item risk">
        <div class="tl-date">Hoje</div>
        <div class="tl-text">
          {{ $milestone->diasEmRisco() }} dias em risco sem resposta do grupo{{ $milestone->alerta_risco_prolongado_em ? ' — orientador e admin notificados' : '' }}.
        </div>
      </div>
    </div>
  </div>

  <div class="card">
    <h2>Horas do grupo original</h2>
    <p class="sub-h">
      As horas já creditadas ao grupo{{ $grupo ? ' "'.$grupo->nome.'"' : '' }} são preservadas, independente da decisão abaixo.
    </p>
    <div class="hours-box">
      <span>Horas já creditadas (milestones concluídos)</span>
      <span class="num">{{ $horasCreditadas }}h</span>
    </div>
  </div>

  <form method="POST" action="{{ route('admin.excecoes.resolver', $milestone) }}">
    @csrf
    <div class="card">
      <h2>O que fazer com o milestone remanescente?</h2>
      <div class="radio-pick">
        <label class="radio-opt {{ $podeReabrir ? 'active' : 'desativado' }}">
          <input type="radio" name="decisao" value="reabrir" @checked($podeReabrir) @disabled(! $podeReabrir)>
          <div>
            <div class="opt-title">Reabrir para outro grupo</div>
            <div class="opt-desc">
              O milestone {{ $milestone->ordem }} (e os seguintes) volta para "aberta p/ candidatura".
              As {{ $horasCreditadas }}h do grupo original ficam garantidas e viram certificado agora.
              @unless ($podeReabrir)
                <br><strong>Disponível após {{ $diasParaReabrir }} dias em risco (hoje: {{ $milestone->diasEmRisco() }}).</strong>
              @endunless
            </div>
          </div>
        </label>
        <label class="radio-opt {{ $podeReabrir ? '' : 'active' }}">
          <input type="radio" name="decisao" value="mais_prazo" @checked(! $podeReabrir)>
          <div>
            <div class="opt-title">Dar mais prazo ao grupo atual</div>
            <div class="opt-desc">
              Concede mais
              <input type="number" name="dias_extras" value="{{ old('dias_extras', 7) }}" min="1" max="90" class="dias-extras" aria-label="Dias extras">
              dias ao grupo antes de decidir pela reabertura.
            </div>
          </div>
        </label>
        <label class="radio-opt">
          <input type="radio" name="decisao" value="abandonar">
          <div>
            <div class="opt-title">Marcar demanda como abandonada</div>
            <div class="opt-desc">Encerra a demanda sem concluir; as horas já creditadas viram certificado e a instituição pode cadastrar novamente depois.</div>
          </div>
        </label>
      </div>

      <div class="field">
        <label for="observacao">Observação (registrada na auditoria)</label>
        <textarea id="observacao" name="observacao" placeholder="Explique brevemente o motivo da decisão."></textarea>
      </div>

      <div class="form-actions">
        <button type="submit" class="btn btn-primary">Confirmar decisão</button>
        <a href="{{ route('admin.excecoes.index') }}" class="btn btn-outline">Cancelar</a>
      </div>
    </div>
  </form>
@endsection

@push('scripts')
<script>
  document.querySelectorAll('.radio-opt input[type=radio]').forEach(input => {
    input.addEventListener('change', () => {
      document.querySelectorAll('.radio-opt').forEach(o => o.classList.remove('active'));
      input.closest('.radio-opt').classList.add('active');
    });
  });
</script>
@endpush
