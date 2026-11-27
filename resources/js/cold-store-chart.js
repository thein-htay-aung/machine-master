import Chart from 'chart.js/auto';

const canvas = document.getElementById('cold-store-chart');

if (canvas) {
    const { stores, hourly } = JSON.parse(canvas.dataset.chart);
    const colors = ['#0284c7', '#dc2626', '#16a34a', '#9333ea', '#d97706', '#0f766e'];
    const labels = Array.from({ length: 24 }, (_, hour) => `${String(hour).padStart(2, '0')}:00`);

    new Chart(canvas, {
        type: 'line',
        data: {
            labels,
            datasets: Object.entries(stores).map(([key, name], index) => ({
                label: name,
                data: labels.map((_, hour) => hourly[key]?.[hour] ?? null),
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
                tooltip: { callbacks: { label: context => `${context.dataset.label}: ${context.parsed.y.toFixed(1)} °C average` } },
                legend: { labels: { boxWidth: 16 } },
            },
            scales: {
                y: { title: { display: true, text: 'Temperature (°C)' } },
                x: { title: { display: true, text: 'Hour' } },
            },
        },
    });
}
