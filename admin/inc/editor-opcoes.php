<section class="mt-4 border rounded p-3" data-editor-opcoes>
    <h2>Opções do cardápio</h2>
    <p class="form-text">Use mínimo 0 para grupos opcionais. Defina o máximo de escolhas por item.</p>
    <input type="hidden" name="option_groups" value="<?= e(json_encode($groups, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)) ?>">
    <div data-grupos></div>
    <button type="button" class="btn btn-outline-secondary btn-sm" data-add-grupo>Adicionar grupo</button>
    <noscript>Ative o JavaScript para editar os adicionais.</noscript>
    <template data-grupo-template>
        <fieldset class="border rounded p-3 mb-3">
            <div class="row g-2 mb-3">
                <label class="col-sm-8">Nome do grupo <input class="form-control" data-titulo required></label>
                <label class="col-6 col-sm-2">Mínimo <input type="number" min="0" max="100" class="form-control" data-min required></label>
                <label class="col-6 col-sm-2">Máximo <input type="number" min="1" max="100" class="form-control" data-max required></label>
            </div>
            <div data-opcoes></div>
            <div class="d-flex flex-wrap gap-2">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-add-opcao>Adicionar opção</button>
                <button type="button" class="btn btn-outline-danger btn-sm" data-remover-grupo>Remover grupo</button>
            </div>
        </fieldset>
    </template>
    <template data-opcao-template>
        <div class="row g-2 align-items-end mb-2" data-opcao>
            <label class="col-7">Opção <input class="form-control" data-nome required></label>
            <label class="col-5">Preço adicional (R$) <input type="number" min="0" max="99999.99" step="0.01" class="form-control" data-preco required></label>
            <div class="col-12"><button type="button" class="btn btn-outline-danger btn-sm" data-remover-opcao>Remover opção</button></div>
        </div>
    </template>
</section>
<script src="../js/editor-opcoes.js" defer></script>
