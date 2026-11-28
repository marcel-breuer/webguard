import {
    CategoryScale,
    Chart,
    Filler,
    Legend,
    LinearScale,
    LineController,
    LineElement,
    PointElement,
    Tooltip,
    type ChartConfiguration,
} from "chart.js";

Chart.register(CategoryScale, Filler, Legend, LinearScale, LineController, LineElement, PointElement, Tooltip);

export function createLineChart(canvas: HTMLCanvasElement, configuration: ChartConfiguration<"line">): Chart<"line"> {
    return new Chart(canvas, configuration);
}
