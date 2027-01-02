import pdfMake from 'pdfmake/build/pdfmake';
import fonts from 'pdfmake/build/vfs_fonts';

pdfMake.addVirtualFileSystem(fonts);

export function resumePdf({ template, name, headline, contact, sections }) {
    const compact = template === 'compact';
    const classic = template === 'classic';
    const accent = classic ? '#202832' : compact ? '#07675f' : '#075da4';
    const alignment = classic ? 'center' : 'left';
    const content = [
        { text: name, fontSize: compact ? 19 : 24, bold: true, alignment },
        { text: headline || '', fontSize: 13, color: accent, alignment },
        { text: contact, fontSize: 10, marginTop: 4, alignment },
        { canvas: [{ type: 'line', x1: 0, y1: 0, x2: compact ? 544 : 520, y2: 0, lineWidth: 1.4, lineColor: accent }], marginTop: 9 },
    ];
    for (const { label, entries } of sections) {
        content.push({
            text: classic ? label : label.toUpperCase(), headlineLevel: 1,
            fontSize: classic ? 13 : 11, bold: true, color: accent, alignment,
            marginTop: compact ? 9 : 16, marginBottom: 3, decoration: classic ? 'underline' : undefined,
        });
        entries.forEach(({ title, period, text }, index) => {
            if (title || period) {
                content.push({
                    text: [title, period].filter(Boolean).join('  ·  '), bold: true,
                    marginTop: index ? 6 : 0, headlineLevel: text ? 2 : undefined,
                });
            }
            if (text) content.push({ text });
        });
    }

    return pdfMake.createPdf({
        info: { title: name + ' — Resume' },
        pageSize: 'LETTER', pageMargins: compact ? 34 : 46,
        defaultStyle: { fontSize: compact ? 10 : 11, color: '#16253c', lineHeight: compact ? 1.1 : 1.2 },
        content,
        pageBreakBefore: (node, page) => node.headlineLevel && !page.getFollowingNodesOnPage().length,
    });
}

export function coverLetterPdf({ name, email, date, text }) {
    return pdfMake.createPdf({
        info: { title: name + ' — Cover letter' },
        pageSize: 'LETTER', pageMargins: 50,
        defaultStyle: { fontSize: 11, color: '#16253c', lineHeight: 1.3 },
        content: [
            { text: name.trim(), bold: true, fontSize: 22 },
            { text: email.trim(), color: '#075da4' },
            { canvas: [{ type: 'line', x1: 0, y1: 0, x2: 512, y2: 0, lineWidth: 1.4, lineColor: '#075da4' }], marginTop: 10 },
            { text: date, margin: [0, 16, 0, 18] },
            { text },
        ],
    });
}
