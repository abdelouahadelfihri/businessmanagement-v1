{{-- A card of label / value rows. $rows: label => value, or label => ['value' => ..., 'href' => ..., 'copy' => true, 'multiline' => true] --}}
<div class="card shadow-sm mb-3">
    <div class="card-header fw-semibold"><i class="bi {{ $icon }}"></i> {{ $title }}</div>
    <ul class="list-group list-group-flush">
        @foreach($rows as $label => $row)
            @php
                $row = is_array($row) ? $row : ['value' => $row];
                $value = $row['value'];
            @endphp
            <li class="list-group-item d-flex justify-content-between gap-3">
                <span class="text-muted small text-nowrap">{{ $label }}</span>
                <span class="text-end text-break">
                    @if(blank($value))
                        <span class="text-muted">—</span>
                    @elseif(isset($row['href']))
                        <a href="{{ $row['href'] }}" @if(str_starts_with($row['href'], 'http')) target="_blank" rel="noopener noreferrer" @endif>{{ $value }}</a>
                    @elseif($row['multiline'] ?? false)
                        {!! nl2br(e($value)) !!}
                    @else
                        {{ $value }}
                    @endif
                    @if(($row['copy'] ?? false) && filled($value))
                        <button type="button" class="btn btn-sm btn-link p-0 ms-1 d-print-none" data-copy="{{ $value }}" aria-label="Copy {{ $label }}" title="Copy"><i class="bi bi-copy"></i></button>
                    @endif
                </span>
            </li>
        @endforeach
    </ul>
</div>

@once
    @push('scripts')
        <script>
            document.addEventListener('click', async function (e) {
                const button = e.target.closest('[data-copy]');
                if (!button) return;
                try {
                    await navigator.clipboard.writeText(button.dataset.copy);
                } catch (error) {
                    // The clipboard is only available on https and localhost
                    const area = document.createElement('textarea');
                    area.value = button.dataset.copy;
                    document.body.append(area);
                    area.select();
                    const copied = document.execCommand('copy');
                    area.remove();
                    if (!copied) return;
                }
                const icon = button.querySelector('i');
                icon.className = 'bi bi-check-lg text-success';
                setTimeout(() => icon.className = 'bi bi-copy', 1500);
            });
        </script>
    @endpush
@endonce
