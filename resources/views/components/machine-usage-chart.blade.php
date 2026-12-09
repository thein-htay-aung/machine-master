<div class="card border mb-4">
    <div class="card-body">
        <h6 class="mb-1">{{ $title }}</h6>
        <p class="small text-muted mb-3">{{ $description }}</p>
        @unless($hasValues)
            <p class="small text-muted mb-3">No recorded values are available for this month.</p>
        @endunless
        <div style="position: relative; height: 320px;">
            <canvas class="machine-usage-chart" data-chart="{{ json_encode($chartData) }}"
                role="img" aria-label="{{ $title }}. Values are also available in the table."></canvas>
        </div>
    </div>
</div>
