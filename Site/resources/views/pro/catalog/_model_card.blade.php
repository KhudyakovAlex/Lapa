<div class="card" data-model>
    <h2 class="model-card-title">Модель «{{ $selectedModel->title }}»</h2>
    @if ($selectedModel->archived_at)
        <p data-archive-notice><span class="archive-label">В архиве</span> Нет действующих предложений. Добавьте предложение, чтобы вернуть модель в активные.</p>
    @endif
    @include('pro.catalog._model_form', [
        'model' => $selectedModel,
        'categories' => $categories,
        'selectedCategory' => $selectedModel->category_id,
    ])
</div>
