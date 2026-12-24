{{-- The symbol from a shop's logo: $icon is ana-food, ana-furniture or ana-shop. --}}
@foreach ([48, 192] as $size)
<link rel="icon" type="image/png" sizes="{{ $size }}x{{ $size }}" href="{{ \App\Support\BrandAsset::url("images/favicon/{$icon}-{$size}.png") }}">
@endforeach
<link rel="apple-touch-icon" sizes="180x180" href="{{ \App\Support\BrandAsset::url("images/favicon/{$icon}-180.png") }}">
