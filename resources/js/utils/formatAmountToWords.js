/**
 * Convert a decimal amount (e.g. 1234567.89) into a spelled-out English string
 * suitable for printing on receipts and invoices.
 *
 * Examples:
 *   0.00            -> "Zero Naira Only"
 *   1.00            -> "One Naira Only"
 *   123.45          -> "One Hundred and Twenty-Three Naira, Forty-Five Kobo Only"
 *   1234567.89      -> "One Million, Two Hundred and Thirty-Four Thousand, Five Hundred and Sixty-Seven Naira, Eighty-Nine Kobo Only"
 *
 * This module intentionally exports a single pure function so it can be reused
 * in both server-rendered PHP templates and client-side JavaScript without
 * fragile string manipulation.
 */
export function formatAmountToWords(amount, {
    currencyName = 'Naira',
    subunitName = 'Kobo',
    zeroText = 'Zero',
    onlySuffix = 'Only',
    andWord = 'and',
    delimiter = ', ',
} = {}) {
    // Accept numbers, numeric strings, and handle fractional digits robustly.
    if (typeof amount === 'number') {
        amount = String(amount);
    }

    if (typeof amount !== 'string') {
        amount = String(amount ?? '0');
    }

    // Parse out the integer and fractional parts, guarding against malformed
    // input by falling back to zero.
    let integerPart = '0';
    let fractionPart = '00';

    const dotted = amount.trim();
    if (dotted === '' || isNaN(parseFloat(dotted))) {
        integerPart = '0';
        fractionPart = '00';
    } else {
        const parts = dotted.split('.');
        integerPart = parts[0] || '0';
        if (parts[1] !== undefined) {
            fractionPart = parts[1].length === 1
                ? parts[1] + '0'
                : parts[1].slice(0, 2).padEnd(2, '0');
        } else {
            fractionPart = '00';
        }
    }

    const integerAbs = Math.abs(parseInt(integerPart, 10) || 0);
    const fractionAbs = Math.abs(parseInt(fractionPart, 10) || 0);

    if (integerAbs === 0 && fractionAbs === 0) {
        return `${zeroText} ${currencyName} ${onlySuffix}`.trim();
    }

    const integerWords = integerAbs === 0
        ? ''
        : numberToWords(integerAbs, { andWord, delimiter });

    const fractionWords = fractionAbs === 0
        ? ''
        : numberToWords(fractionAbs, { andWord: '', delimiter: '' });

    const currencyPiece = integerAbs > 0
        ? `${currencyName}${fractionAbs > 0 ? ',' : ''}`
        : '';

    const subunitPiece = fractionAbs > 0
        ? `${delimiter}${fractionWords} ${subunitName}`
        : '';

    const onlyPiece = onlySuffix !== '' ? ` ${onlySuffix}` : '';

    return `${integerWords}${currencyPiece}${subunitPiece}${onlyPiece}`.trim();
}

/**
 * Convert a non-negative integer into English words.
 *
 * This is the classic "check printing" algorithm, supporting up to trillions.
 */
export function numberToWords(n, {
    andWord = 'and',
    delimiter = ', ',
} = {}) {
    if (!Number.isInteger(n)) {
        n = Math.round(Number(n) || 0);
    }

    n = Math.abs(n);

    if (n === 0) {
        return 'Zero';
    }

    const chunks = [];
    let remaining = n;

    let placeIndex = 0;
    while (remaining > 0) {
        const chunk = remaining % 1000;
        if (chunk > 0) {
            chunks.unshift({
                value: chunk,
                place: placeIndex,
            });
        }
        remaining = Math.floor(remaining / 1000);
        placeIndex += 1;
    }

    const scaleNames = [
        '',
        'Thousand',
        'Million',
        'Billion',
        'Trillion',
        'Quadrillion',
    ];

    const pieces = chunks.map((chunk, idx) => {
        const chunkWords = hundredsToWords(chunk.value, { andWord });

        const hasPrevious = idx > 0;
        const placeName = scaleNames[chunk.place] || '';

        if (!placeName) {
            return chunkWords;
        }

        if (hasPrevious && chunkWords && placeName) {
            return `${chunkWords} ${placeName}`;
        }

        return `${chunkWords}${chunkWords && placeName ? ' ' : ''}${placeName}`.trim();
    }).filter(Boolean);

    if (pieces.length === 0) {
        return 'Zero';
    }

    // Join scale-separated chunks (Million, Thousand, etc.) with commas,
    // but keep the "and" inside a single chunk intact.
    return pieces.join(delimiter);
}

/**
 * Convert a three-digit number (0-999) into English words, including an
 * optional "and" between hundreds and tens/units.
 */
function hundredsToWords(n, { andWord = 'and' }) {
    if (n === 0) {
        return '';
    }

    const hundreds = Math.floor(n / 100);
    const remainder = n % 100;

    const parts = [];

    if (hundreds > 0) {
        parts.push(tensToWords(hundreds) + ' Hundred');
    }

    if (remainder > 0) {
        if (parts.length > 0 && andWord) {
            parts.push(andWord);
        }

        parts.push(tensToWords(remainder));
    }

    return parts.join(' ');
}

/**
 * Convert a number < 1000 into English words, handling the hyphenation rules
 * for 21-99.
 */
function tensToWords(n) {
    const units = [
        '', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine',
        'Ten', 'Eleven', 'Twelve', 'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen',
        'Seventeen', 'Eighteen', 'Nineteen',
    ];

    const tens = [
        '', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety',
    ];

    if (n < 20) {
        return units[n] || '';
    }

    const tensPart = Math.floor(n / 10);
    const unitsPart = n % 10;

    if (unitsPart === 0) {
        return tens[tensPart];
    }

    return `${tens[tensPart]}-${units[unitsPart]}`;
}

export default formatAmountToWords;
