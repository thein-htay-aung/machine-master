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

const equipmentCanvas = document.getElementById('cold-store-equipment-chart');

if (equipmentCanvas) {
    const readings = JSON.parse(equipmentCanvas.dataset.chart);
    const signals = [
        ['power', 'Power'],
        ['compressor', 'Compressor'],
        ['condenser', 'Condenser'],
        ['evaporator', 'Evaporator'],
        ['defrost', 'Defrost'],
    ];
    const states = [
        { value: true, label: 'On', color: '#176b46', pointStyle: 'circle' },
        { value: false, label: 'Off', color: '#a84c58', pointStyle: 'rectRot' },
        { value: null, label: 'Unknown', color: '#6e7e87', pointStyle: 'crossRot' },
    ];
    const datasets = states.map(state => ({
        label: state.label,
        data: readings.flatMap(reading => signals.flatMap(([key, label], index) => (
            reading[key] === state.value
                ? [{ x: reading.minute, y: index, signal: label, time: reading.time }]
                : []
        ))),
        backgroundColor: state.color,
        borderColor: state.color,
        pointStyle: state.pointStyle,
        pointRadius: 3,
        pointHoverRadius: 6,
        showLine: false,
    }));

    new Chart(equipmentCanvas, {
        type: 'scatter',
        data: { datasets },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            parsing: false,
            plugins: {
                legend: {
                    labels: { usePointStyle: true, boxWidth: 9, padding: 14, color: '#506875', font: { size: 11 } },
                },
                tooltip: {
                    backgroundColor: '#14394b',
                    padding: 10,
                    callbacks: {
                        title: items => items[0]?.raw.time ?? '',
                        label: context => `${context.raw.signal}: ${context.dataset.label}`,
                    },
                },
            },
            scales: {
                x: {
                    type: 'linear',
                    min: 0,
                    max: 1440,
                    grid: { color: '#edf2f4' },
                    ticks: {
                        stepSize: 60,
                        maxRotation: 0,
                        color: '#5b707a',
                        font: { size: 10 },
                        callback: value => `${String(Math.floor(value / 60)).padStart(2, '0')}:00`,
                    },
                },
                y: {
                    type: 'category',
                    labels: signals.map(([, label]) => label),
                    offset: true,
                    grid: { color: '#edf2f4' },
                    ticks: { color: '#365665', font: { size: 11 } },
                },
            },
        },
    });
}
