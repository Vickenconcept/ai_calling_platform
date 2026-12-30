/**
 * Draws the icon inside the hovered element again, stroke by stroke, as if it were being written.
 * Each shape is measured, so long and short strokes all start and finish together.
 */
export function drawIcon(event: Event): void {
    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        return;
    }

    const shapes = (
        event.currentTarget as Element
    ).querySelectorAll<SVGGeometryElement>(
        'svg :is(path, line, polyline, polygon, rect, circle, ellipse)',
    );

    shapes.forEach((shape) => {
        const length = shape.getTotalLength();
        const dashes = `${length} ${length}`;

        // Moving the pointer back and forth starts it afresh rather than stacking drawings.
        shape.getAnimations().forEach((animation) => animation.cancel());
        shape.animate(
            [
                { strokeDasharray: dashes, strokeDashoffset: length },
                { strokeDasharray: dashes, strokeDashoffset: 0 },
            ],
            { duration: 700, easing: 'ease-in-out' },
        );
    });
}
