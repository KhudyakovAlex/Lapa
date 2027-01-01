// В эскизе стоимость света распределяем между помещениями поровну.
// Остаток округления оставляем в цене единственного хаба.
export const roomPrice = (base, count) => Math.floor((base - 4000) / count);

export function quote(base, count, active, { iron, motion, finish }) {
    return {
        price: base - (count - active) * roomPrice(base, count) + (iron ? 1500 : 0)
            + (motion ? 900 : 0) + (finish ? active * 300 : 0),
        work: active * 500 + (iron ? 200 : 0) + (motion ? 300 : 0),
    };
}
