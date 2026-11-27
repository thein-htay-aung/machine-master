import Chart from 'chart.js/auto';

const colors = ['#0284c7', '#dc2626', '#16a34a', '#9333ea'];
const labels = Array.from({ length: 24 }, (_, hour) => `${String(hour).padStart(2, '0')}:00`);

document.querySelectorAll('[data-room-chart]').forEach(canvas => {
    const { locations, hourly } = JSON.parse(canvas.dataset.chart);
    const metric = canvas.dataset.roomChart;
    const unit = metric === 'temperature' ? '°C' : '%';

    new Chart(canvas, {
        type: 'line',
        data: {
            labels,
            datasets: Object.entries(locations).map(([key, name], index) => ({
                label: name,
                data: labels.map((_, hour) => hourly[key]?.[hour]?.[metric] ?? null),
                borderColor: colors[index % colors.length],
                backgroundColor: colors[index % colors.length],
                borderWidth: 2,
                pointRadius: 2,
                pointHoverRadius: 5,
                spanGaps: false,
            })),
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                tooltip: { callbacks: { label: context => `${context.dataset.label}: ${context.parsed.y.toFixed(1)} ${unit} average` } },
                legend: { labels: { boxWidth: 16 } },
            },
            scales: {
                y: { title: { display: true, text: metric === 'temperature' ? 'Temperature (°C)' : 'Humidity (%)' } },
                x: { title: { display: true, text: 'Hour' } },
            },
        },
    });
});
