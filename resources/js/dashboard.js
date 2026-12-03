import {
    BarController, BarElement, CategoryScale, Chart, Legend, LinearScale, Tooltip,
} from 'chart.js';

Chart.register(BarController, BarElement, CategoryScale, LinearScale, Tooltip, Legend);
Chart.defaults.font.family = getComputedStyle(document.body).fontFamily;
Chart.defaults.color = '#5b6b66';

const COLORS = {
    present: '#1f7a4d',
    late: '#c98a14',
    excused: '#3b86b8',
    absent: '#b3261e',
};

const canvas = document.getElementById('attendanceChart');
const empty = document.getElementById('chartEmpty');
const buttons = document.querySelectorAll('#chartRange [data-range]');
let chart = null;
let request = null;

function render(data) {
    chart?.destroy();
    chart = null;

    const hasData = data.total > 0;
    canvas.classList.toggle('d-none', !hasData);
    empty.classList.toggle('d-none', hasData);
    canvas.setAttribute(
        'aria-label',
        `Grafik batang rekapitulasi kehadiran, total ${data.total} catatan pada ${data.labels.length} periode.`,
    );
    if (!hasData) return;

    chart = new Chart(canvas, {
        type: 'bar',
        data: {
            labels: data.labels,
            datasets: data.datasets.map((set) => ({
                label: set.label,
                data: set.data,
                backgroundColor: COLORS[set.key],
                borderRadius: 3,
                maxBarThickness: 36,
            })),
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            interaction: { mode: 'index', intersect: false },
            scales: {
                x: { stacked: true, grid: { display: false } },
                y: { stacked: true, beginAtZero: true, ticks: { precision: 0 } },
            },
            plugins: { legend: { position: 'bottom', labels: { boxWidth: 12, usePointStyle: true } } },
        },
    });
}

async function load(range) {
    request?.abort();
    request = new AbortController();

    try {
        const response = await fetch(`${canvas.dataset.url}?range=${range}`, {
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            signal: request.signal,
        });
        if (!response.ok) throw new Error(String(response.status));
        render(await response.json());
    } catch (error) {
        if (error.name !== 'AbortError') window.toast?.('Grafik gagal dimuat. Coba lagi.', 'danger');
    }
}

buttons.forEach((button) => {
    button.addEventListener('click', () => {
        buttons.forEach((other) => {
            const active = other === button;
            other.classList.toggle('active', active);
            other.setAttribute('aria-pressed', String(active));
        });
        load(button.dataset.range);
    });
});

load('daily');
