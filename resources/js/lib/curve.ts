/** A smooth line through the points, as an SVG path. */
export function smooth(points: [number, number][]): string {
    return points.reduce((path, [x, y], i) => {
        if (i === 0) {
            return `M${x},${y}`;
        }

        const [px, py] = points[i - 1];
        const mid = (px + x) / 2;

        return `${path} C${mid},${py} ${mid},${y} ${x},${y}`;
    }, '');
}
