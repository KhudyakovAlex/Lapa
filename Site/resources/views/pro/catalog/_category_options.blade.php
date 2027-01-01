@foreach ($categories as $category)
    @continue($category->hub_part_key === 'root')
    <option value="{{ $category->id }}" @selected($currentCategory === (string) $category->id)>{{ $category->hub_part_key ? 'Хаб · ' : '' }}{{ $category->title }}</option>
@endforeach
