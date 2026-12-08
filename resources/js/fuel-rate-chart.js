import Chart from 'chart.js/auto';

const canvas = document.getElementById('fuel-rate-chart');

if (canvas) {
    const { labels, machines } = JSON.parse(canvas.dataset.chart);
    const colors = ['#2563eb', '#dc2626', '#059669', '#9333ea', '#d97706', '#0f766e'];

    new Chart(canvas, {
        type: 'line',
        data: {
            labels,
            datasets: machines.map((machine, index) => ({
                label: machine.name,
                data: machine.rates,
                borderColor: colors[index % colors.length],
                backgroundColor: colors[index % colors.length],
                borderWidth: 2,
                pointRadius: 3,
                pointHoverRadius: 5,
                spanGaps: false,
            })),
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            interaction: { mode: 'nearest', intersect: false },
            plugins: {
                legend: { labels: { boxWidth: 16 } },
                tooltip: {
                    callbacks: {
                        label: context => `${context.dataset.label}: ${context.parsed.y.toFixed(2)} L/h`,
                    },
                },
            },
            scales: {
                x: { title: { display: true, text: 'Date' } },
                y: { beginAtZero: true, title: { display: true, text: 'Fuel rate (L/h)' } },
            },
        },
    });
}
