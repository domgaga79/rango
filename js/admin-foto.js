const photoInput = document.querySelector('#imagem-produto');
const photoPreview = document.querySelector('[data-photo-preview]');
const existingPhoto = photoPreview.src;
const existingAlt = photoPreview.alt;
const usesPlaceholder = photoPreview.classList.contains('admin-placeholder');
let previewUrl;

photoInput.addEventListener('change', () => {
    if (previewUrl) URL.revokeObjectURL(previewUrl);
    const file = photoInput.files[0];
    previewUrl = file && file.type.startsWith('image/') ? URL.createObjectURL(file) : undefined;
    photoPreview.src = previewUrl || existingPhoto;
    photoPreview.alt = previewUrl ? 'Prévia da nova foto' : existingAlt;
    photoPreview.classList.toggle('admin-placeholder', !previewUrl && usesPlaceholder);
});
