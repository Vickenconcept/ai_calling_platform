/** A plan as customers and visitors see it. */
export type PlanOffer = {
    id: number;
    name: string;
    description: string | null;
    price_cents: number;
    credit_cents: number;
    rollover: boolean;
    highlighted: boolean;
    per_minute_cents: number;
    minutes: number | null;
    offers: string[];
};

/** $20, or $20.50 when there are cents to show. */
export const dollars = (cents: number) =>
    `${cents < 0 ? '-' : ''}$${(Math.abs(cents) / 100).toLocaleString('en', {
        minimumFractionDigits: cents % 100 ? 2 : 0,
        maximumFractionDigits: 2,
    })}`;
