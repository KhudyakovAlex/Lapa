<div class="card" data-model>
    <h2 class="model-card-title">Модель «{{ $selectedModel->title }}»</h2>
    @include('pro.catalog._model_form', [
        'model' => $selectedModel,
        'categories' => $categories,
        'selectedCategory' => $selectedModel->category_id,
    ])
</div>
