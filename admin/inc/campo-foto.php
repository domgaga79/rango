<div class="mt-3">
    <label class="form-label" for="imagem-produto">Foto do produto</label>
    <img src="../images/<?= rawurlencode($productPhoto) ?>" width="105" height="105"
         alt="<?= $productPhoto === 'rango-logo.jpeg' ? 'Imagem padrão da loja' : 'Foto atual do produto' ?>"
         data-photo-preview<?= $productPhoto === 'rango-logo.jpeg' ? ' class="admin-placeholder"' : '' ?>>
    <input id="imagem-produto" type="file" name="image" class="form-control"
           accept="image/jpeg,image/png,image/webp" aria-describedby="foto-ajuda">
    <p id="foto-ajuda" class="form-text">JPG, PNG ou WebP. Até 2 MB.</p>
</div>
<script src="../js/admin-foto.js?v=1" defer></script>
