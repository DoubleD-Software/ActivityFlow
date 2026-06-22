import QRCode from 'qrcode';

export async function generateSepaQrSvg(iban, bic, holder, amount, remittance) {
    const cleanIban = (iban ?? '').replace(/\s+/g, '');
    const cleanBic = (bic ?? '').replace(/\s+/g, '');
    const cleanHolder = (holder ?? '').trim();
    const cleanRef = (remittance ?? '').toString().trim().slice(0, 140);
    const amountNum = typeof amount === 'number' ? amount : parseFloat(amount);
    const amountText = Number.isFinite(amountNum) ? amountNum.toFixed(2) : '';
    const payload = [
        'BCD',
        '001',
        '1',
        'SCT',
        cleanBic,
        cleanHolder,
        cleanIban,
        amountText ? `EUR${amountText}` : '',
        '',
        '',
        cleanRef,
        '',
    ].join('\n');

    return QRCode.toString(payload, {
        type: 'svg',
        errorCorrectionLevel: 'M',
    });
}

if (typeof window !== 'undefined') {
    window.generateSepaQrSvg = generateSepaQrSvg;
}

export default generateSepaQrSvg;
