import Chart from 'chart.js/auto';

const colors = ['#2563eb', '#dc2626', '#059669', '#9333ea', '#d97706', '#0f766e', '#be185d', '#4f46e5'];

document.querySelectorAll('.machine-usage-chart').forEach((canvas) => {
    const { labels, machines, unit } = JSON.parse(canvas.dataset.chart);

    new Chart(canvas, {
        type: 'line',
        data: {
            labels,
            datasets: machines.map((machine, index) => ({
                label: machine.name,
                data: machine.values,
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
                        label: context => `${context.dataset.label}: ${context.parsed.y.toLocaleString(undefined, { maximumFractionDigits: 2 })} ${unit}`,
                    },
                },
            },
            scales: {
                x: { title: { display: true, text: 'Date' } },
                y: {
                    beginAtZero: true,
                    title: { display: true, text: unit },
                    ticks: ['L', 'kWh', 'MWh'].includes(unit) ? {} : { precision: 0 },
                },
            },
        },
    });
});
