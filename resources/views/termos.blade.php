@extends('layouts.auth')

@section('titulo', 'Termos de uso e privacidade — ConectaExtensão')

{{--
  Texto-base que descreve o que a plataforma realmente faz com os dados.
  Antes do uso com instituições reais, revise com a coordenação de extensão
  e com o setor jurídico/LGPD da universidade.
--}}

@push('estilos')
<style>
  .doc{ max-width: 760px; margin: 0 auto; padding: 24px 24px 72px; }
  .doc-card{ background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius-card); padding: 40px 44px; }
  .doc h1{ font-size: 28px; }
  .doc h2{ font-size: 20px; margin-top: 36px; padding-top: 8px; }
  .doc h3{ font-size: 16px; margin-top: 22px; }
  .doc p, .doc li{ font-size: 15px; line-height: 1.6; color: var(--ink-soft); }
  .doc p{ margin-top: 10px; }
  .doc ul{ margin: 10px 0 0; padding-left: 22px; }
  .doc li{ margin-bottom: 6px; }
  .doc .atualizado{ margin-top: 6px; font-size: 13px; }
  .doc nav{ margin-top: 18px; display: flex; gap: 18px; font-size: 14px; font-weight: 700; }
  .doc nav a{ color: var(--primary); }
  @media (max-width: 560px){ .doc-card{ padding: 28px 22px; } }
</style>
@endpush

@section('body')
<div class="top centered">
  <a href="{{ route('landing') }}" class="logo">ConectaExtensão</a>
</div>

<div class="doc">
  <div class="doc-card">
    <h1>Termos de uso e privacidade</h1>
    <p class="atualizado">Última atualização: novembro de 2026</p>
    <nav>
      <a href="#termos">Termos de uso</a>
      <a href="#privacidade">Política de privacidade</a>
    </nav>

    <h2 id="termos">Termos de uso</h2>

    <h3>O que é a plataforma</h3>
    <p>O ConectaExtensão conecta demandas de instituições da comunidade (ONGs, escolas públicas, associações e órgãos públicos) a grupos de estudantes, dentro das atividades de extensão da universidade. As horas realizadas são registradas e certificadas pela plataforma.</p>

    <h3>Contas e responsabilidades</h3>
    <ul>
      <li>Cada pessoa usa a própria conta e é responsável pelas informações que cadastra.</li>
      <li>Instituições só publicam demandas depois que a coordenação de extensão valida o cadastro.</li>
      <li>Toda demanda passa por triagem da coordenação, incluindo um checklist ético: a extensão não substitui serviços que a instituição deveria contratar de um profissional.</li>
      <li>Estudantes atuam em grupo, sob orientação de um professor, e as horas só são creditadas depois da validação das entregas.</li>
      <li>Entregas devem ser trabalho do próprio grupo. Conteúdo ofensivo, plágio ou dados pessoais de terceiros sem autorização podem levar à remoção do conteúdo e à suspensão da conta.</li>
    </ul>

    <h3>Certificados</h3>
    <p>Os certificados são emitidos quando as etapas da demanda são validadas. Cada um tem um código que qualquer pessoa pode conferir na página pública de verificação.</p>

    <h2 id="privacidade">Política de privacidade</h2>

    <h3>Quais dados coletamos</h3>
    <ul>
      <li><strong>Estudantes:</strong> nome, e-mail, curso e matrícula.</li>
      <li><strong>Instituições:</strong> nome, tipo, responsável, e-mail, telefone e descrição.</li>
      <li><strong>Professores e coordenação:</strong> nome, e-mail e departamento.</li>
      <li><strong>Uso da plataforma:</strong> demandas, candidaturas, arquivos de entrega, validações, horas creditadas e o histórico de mudanças de status.</li>
    </ul>

    <h3>Para que usamos</h3>
    <p>Somente para operar as atividades de extensão: triagem das demandas, formação de grupos, acompanhamento das entregas, emissão de certificados e avisos por e-mail e no painel sobre cada etapa. Os dados não são vendidos nem usados para publicidade.</p>

    <h3>Quem tem acesso</h3>
    <ul>
      <li>Arquivos de entrega: o grupo responsável, o professor orientador, a instituição da demanda, a coordenação e a administração.</li>
      <li>Dados de cadastro: a coordenação e a administração da plataforma.</li>
      <li>Verificação pública de certificado: quem tiver o código vê o nome do estudante, a demanda, a instituição, a carga horária e a data de emissão.</li>
    </ul>

    <h3>Seus direitos</h3>
    <p>Conforme a Lei Geral de Proteção de Dados (Lei nº 13.709/2018), você pode pedir acesso, correção ou exclusão dos seus dados pela coordenação de extensão. Registros de horas e certificados já emitidos podem ser mantidos pelo período exigido para comprovação acadêmica.</p>
  </div>
</div>
@endsection
