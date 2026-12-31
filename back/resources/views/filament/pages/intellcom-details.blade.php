@php($media = $getState())
<div style="min-width:12rem;max-width:23rem;white-space:normal;overflow-wrap:anywhere;padding:.5rem">
    @if (!empty($media['thumbnail']))
        <img src="{{ $media['thumbnail'] }}" loading="lazy" width="96" height="72"
             style="object-fit:contain" alt="პროდუქტის ფოტო">
    @endif
    @if (filled($media['description'] ?? '') || !empty($media['features']))
        <details>
            <summary style="cursor:pointer;padding:.5rem 0">სრული აღწერა</summary>
            <p style="white-space:pre-line">{{ $media['description'] }}</p>
            <dl>
                @foreach ($media['features'] as [$label, $value])
                    <dt style="font-weight:600">{{ $label }}</dt>
                    <dd>{{ $value }}</dd>
                @endforeach
            </dl>
        </details>
    @elseif (empty($media['thumbnail']))
        <small>—</small>
    @endif
</div>
