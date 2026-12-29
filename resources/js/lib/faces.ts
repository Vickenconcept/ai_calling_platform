/** Portraits we own, used as people in the example scenes on the public pages. */
const ours = (name: string) => `/images/agents/african/${name}.webp`;
const others = (name: string) => `/images/agents/${name}.webp`;

export const faces = {
    ada: ours('receptionist'),
    emeka: ours('lead_qualifier'),
    zainab: ours('reminder'),
    funmi: ours('appointment_setter'),
    tunde: ours('survey'),
    bello: ours('payment_reminder'),
    mei: others('receptionist'),
    david: others('lead_qualifier'),
    grace: others('appointment_setter'),
};

/** Everyone but Ada, who is always the agent. */
export const customers = [
    faces.tunde,
    faces.funmi,
    faces.david,
    faces.bello,
    faces.mei,
    faces.zainab,
    faces.emeka,
    faces.grace,
];
