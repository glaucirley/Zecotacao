@if(app()->environment('staging'))
@php($isFixed = $fixed ?? false)
<div role="status" aria-label="Ambiente de Homologação" style="background: #b45309; color: #ffffff; font-size: 12px; font-weight: 700; text-align: center; padding: 6px 12px; letter-spacing: 0.04em; z-index: 99999; width: 100%; {{ $isFixed ? 'position: fixed; top: 0; left: 0; right: 0;' : '' }}">
    ⚠ AMBIENTE DE HOMOLOGAÇÃO — DADOS DE TESTE (NÃO É PRODUÇÃO)
</div>
@endif
