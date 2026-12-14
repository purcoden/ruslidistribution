"""
Membuat PDF proposal "Usulan Sistem ERP BINAGROUP".

Jalankan:  python3 scripts/proposal/build_proposal.py
Butuh:     pip install reportlab svglib pillow
Hasil:     docs/Proposal-ERP-BINAGROUP.pdf
"""
import os
import sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from icons import icon_drawing

from reportlab.lib.pagesizes import A4
from reportlab.lib.units import mm
from reportlab.lib import colors
from reportlab.lib.styles import ParagraphStyle
from reportlab.lib.enums import TA_LEFT, TA_CENTER
from reportlab.pdfbase import pdfmetrics
from reportlab.pdfbase.ttfonts import TTFont
from reportlab.platypus import (BaseDocTemplate, PageTemplate, Frame, Paragraph, Spacer, Table, TableStyle,
                                Image, KeepTogether, NextPageTemplate, PageBreak)
from reportlab.platypus.flowables import Flowable
from reportlab.graphics import renderPDF
from reportlab.graphics.shapes import Drawing, Rect, Group
from PIL import Image as PILImage

ROOT = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
OUT = os.path.join(ROOT, 'docs', 'Proposal-ERP-BINAGROUP.pdf')
LOGOS = os.path.join(ROOT, 'public', 'images', 'logos') + os.sep

pdfmetrics.registerFont(TTFont('Sans', '/usr/share/fonts/truetype/liberation/LiberationSans-Regular.ttf'))
pdfmetrics.registerFont(TTFont('Sans-Bold', '/usr/share/fonts/truetype/liberation/LiberationSans-Bold.ttf'))
pdfmetrics.registerFontFamily('Sans', normal='Sans', bold='Sans-Bold')

DARK = colors.HexColor('#0a3b1e')
DARKER = colors.HexColor('#072917')
GREEN = colors.HexColor('#087a30')
TINT = colors.HexColor('#e8f5ec')
ACCENT = colors.HexColor('#fcee00')
INK = colors.HexColor('#101828')
MUTED = colors.HexColor('#5b6b76')
LINE = colors.HexColor('#dbe4de')
AMBER = colors.HexColor('#b54708')
AMBER_T = colors.HexColor('#fef6ee')

W, H = A4
M = 16 * mm
CW = W - 2 * M


def st(name, **kw):
    base = dict(fontName='Sans', fontSize=10, leading=14.4, textColor=INK, alignment=TA_LEFT)
    base.update(kw)
    return ParagraphStyle(name, **base)


body = st('body')
lead = st('lead', fontSize=11, leading=16.4, textColor=colors.HexColor('#2d3b44'))
small = st('small', fontSize=8.6, leading=11.8, textColor=MUTED)
h1 = st('h1', fontName='Sans-Bold', fontSize=16.5, leading=20, textColor=DARK)
h2 = st('h2', fontName='Sans-Bold', fontSize=11, leading=14, textColor=DARK)
cardtxt = st('cardtxt', fontSize=9.2, leading=13.4, textColor=colors.HexColor('#344054'))
sub = st('sub', fontSize=9.6, leading=13.2, textColor=MUTED)


def P(t, s=body):
    return Paragraph(t, s)


def logo_img(name, h):
    w0, h0 = PILImage.open(LOGOS + name).size
    return Image(LOGOS + name, width=h * w0 / h0, height=h)


def icon_box(name, box=9.2 * mm, size=15, bg=TINT, fg=GREEN):
    d = Drawing(box, box)
    d.add(Rect(0, 0, box, box, rx=box * 0.3, ry=box * 0.3, fillColor=bg, strokeColor=None))
    g = Group(icon_drawing(name, size, fg))
    g.translate((box - size) / 2, (box - size) / 2)
    d.add(g)
    return d


def nopad(t, extra=None):
    s = [('LEFTPADDING', (0, 0), (-1, -1), 0), ('RIGHTPADDING', (0, 0), (-1, -1), 0),
         ('TOPPADDING', (0, 0), (-1, -1), 0), ('BOTTOMPADDING', (0, 0), (-1, -1), 0),
         ('VALIGN', (0, 0), (-1, -1), 'TOP')]
    t.setStyle(TableStyle(s + (extra or [])))
    return t


def stack(rows, width, gaps=None):
    data = [[r] for r in rows]
    t = Table(data, colWidths=[width])
    extra = []
    if gaps:
        for i, g in gaps.items():
            extra.append(('BOTTOMPADDING', (0, i), (0, i), g))
    return nopad(t, extra)


def card(icon, title, lines, w, icon_fg=GREEN, icon_bg=TINT, border=LINE, bg=colors.white):
    head = nopad(Table([[icon_box(icon, fg=icon_fg, bg=icon_bg), P(title, h2)]], colWidths=[11.6 * mm, w - 7 * mm - 11.6 * mm]),
                 [('VALIGN', (0, 0), (-1, -1), 'MIDDLE')])
    rows = [head, Spacer(1, 3)]
    for ln in lines:
        rows.append(Paragraph('<font color="#087a30">•</font> ' + ln, cardtxt))
        rows.append(Spacer(1, 2.4))
    inner = stack(rows[:-1] if rows[-1].__class__ is Spacer else rows, w - 7 * mm)
    c = Table([[inner]], colWidths=[w])
    c.setStyle(TableStyle([('BOX', (0, 0), (-1, -1), 0.7, border), ('BACKGROUND', (0, 0), (-1, -1), bg),
                           ('LEFTPADDING', (0, 0), (-1, -1), 3.5 * mm), ('RIGHTPADDING', (0, 0), (-1, -1), 3.5 * mm),
                           ('TOPPADDING', (0, 0), (-1, -1), 4.8 * mm), ('BOTTOMPADDING', (0, 0), (-1, -1), 4.8 * mm),
                           ('ROUNDEDCORNERS', [6, 6, 6, 6]), ('VALIGN', (0, 0), (-1, -1), 'TOP')]))
    return c


def card_v(icon, title, text, w, icon_fg=GREEN, icon_bg=TINT):
    """Kartu sempit: ikon di atas, judul boleh dua baris, teks tanpa bullet."""
    inner = stack([
        icon_box(icon, fg=icon_fg, bg=icon_bg),
        Spacer(1, 2.6 * mm),
        P(title, st('cv_t', fontName='Sans-Bold', fontSize=10.2, leading=13, textColor=DARK)),
        Spacer(1, 1.6 * mm),
        P(text, st('cv_b', fontSize=8.8, leading=12.4, textColor=colors.HexColor('#475467'))),
    ], w - 7 * mm)
    c = Table([[inner]], colWidths=[w])
    c.setStyle(TableStyle([('BOX', (0, 0), (-1, -1), 0.7, LINE), ('BACKGROUND', (0, 0), (-1, -1), colors.white),
                           ('LEFTPADDING', (0, 0), (-1, -1), 3.5 * mm), ('RIGHTPADDING', (0, 0), (-1, -1), 3.5 * mm),
                           ('TOPPADDING', (0, 0), (-1, -1), 4.6 * mm), ('BOTTOMPADDING', (0, 0), (-1, -1), 4.6 * mm),
                           ('ROUNDEDCORNERS', [6, 6, 6, 6]), ('VALIGN', (0, 0), (-1, -1), 'TOP')]))
    return c


def row_of(cells, cols, gap=3.5 * mm):
    w = (CW - gap * (cols - 1)) / cols
    t = Table([cells], colWidths=[w] * cols)
    t.setStyle(TableStyle([('LEFTPADDING', (0, 0), (0, 0), 0), ('LEFTPADDING', (1, 0), (-1, -1), gap),
                           ('RIGHTPADDING', (0, 0), (-1, -1), 0), ('TOPPADDING', (0, 0), (-1, -1), 0),
                           ('BOTTOMPADDING', (0, 0), (-1, -1), 0), ('VALIGN', (0, 0), (-1, -1), 'TOP')]))
    return t


def grid(cards, cols, gap=4.5 * mm):
    w = (CW - gap * (cols - 1)) / cols
    out = []
    for i in range(0, len(cards), cols):
        row = cards[i:i + cols]
        while len(row) < cols:
            row.append('')
        t = Table([row], colWidths=[w] * cols)
        t.setStyle(TableStyle([('LEFTPADDING', (0, 0), (0, 0), 0), ('LEFTPADDING', (1, 0), (-1, -1), gap),
                               ('RIGHTPADDING', (0, 0), (-1, -1), 0), ('TOPPADDING', (0, 0), (-1, -1), 0),
                               ('BOTTOMPADDING', (0, 0), (-1, -1), gap), ('VALIGN', (0, 0), (-1, -1), 'TOP')]))
        out.append(t)
    return out, w


def notebox(title, text, bg=TINT, fg=DARK, border=None):
    inner = stack([P('<b>' + title + '</b>', st('nb_t', fontName='Sans-Bold', fontSize=9.8, leading=13, textColor=fg)),
                   Spacer(1, 1.6 * mm),
                   P(text, st('nb_b', fontSize=9, leading=13, textColor=colors.HexColor('#3b4a54')))], CW - 9 * mm)
    t = Table([[inner]], colWidths=[CW])
    t.setStyle(TableStyle([('BACKGROUND', (0, 0), (-1, -1), bg),
                           ('BOX', (0, 0), (-1, -1), 0.7, border or bg),
                           ('LEFTPADDING', (0, 0), (-1, -1), 4.5 * mm), ('RIGHTPADDING', (0, 0), (-1, -1), 4.5 * mm),
                           ('TOPPADDING', (0, 0), (-1, -1), 4 * mm), ('BOTTOMPADDING', (0, 0), (-1, -1), 4 * mm),
                           ('ROUNDEDCORNERS', [6, 6, 6, 6])]))
    return t


def chips(items, cols=3, gap=3.5 * mm):
    w = (CW - gap * (cols - 1)) / cols
    cells = []
    for icon, title, text in items:
        inner = nopad(Table([[icon_box(icon, box=8 * mm, size=13),
                              stack([P('<b>' + title + '</b>', st('ch_t', fontName='Sans-Bold', fontSize=9.4, leading=12, textColor=DARK)),
                                     P(text, st('ch_b', fontSize=8.4, leading=11.4, textColor=MUTED))], w - 10 * mm - 7 * mm)]],
                            colWidths=[10 * mm, w - 10 * mm - 7 * mm]), [('VALIGN', (0, 0), (-1, -1), 'TOP')])
        c = Table([[inner]], colWidths=[w])
        c.setStyle(TableStyle([('BOX', (0, 0), (-1, -1), 0.7, LINE), ('BACKGROUND', (0, 0), (-1, -1), colors.white),
                               ('LEFTPADDING', (0, 0), (-1, -1), 3.5 * mm), ('RIGHTPADDING', (0, 0), (-1, -1), 3.5 * mm),
                               ('TOPPADDING', (0, 0), (-1, -1), 3.5 * mm), ('BOTTOMPADDING', (0, 0), (-1, -1), 3.5 * mm),
                               ('ROUNDEDCORNERS', [6, 6, 6, 6]), ('VALIGN', (0, 0), (-1, -1), 'TOP')]))
        cells.append(c)
    return row_of(cells, cols, gap)


def section(num, title, subtitle=None):
    tag = Table([[P(num, st('n', fontName='Sans-Bold', fontSize=9.2, textColor=colors.white, alignment=TA_CENTER, leading=11))]],
                colWidths=[6.8 * mm], rowHeights=[6.8 * mm])
    tag.setStyle(TableStyle([('BACKGROUND', (0, 0), (-1, -1), GREEN), ('VALIGN', (0, 0), (-1, -1), 'MIDDLE'),
                             ('ROUNDEDCORNERS', [4, 4, 4, 4]), ('LEFTPADDING', (0, 0), (-1, -1), 0), ('RIGHTPADDING', (0, 0), (-1, -1), 0)]))
    rows = [P(title, h1)] + ([P(subtitle, sub)] if subtitle else [])
    inner = stack(rows, CW - 9.5 * mm, gaps={0: 1.5} if subtitle else None)
    t = nopad(Table([[tag, inner]], colWidths=[9.5 * mm, CW - 9.5 * mm]))
    return KeepTogether([t, Spacer(1, 6 * mm)])


class Rule(Flowable):
    def __init__(self, w, color=LINE, thick=0.6):
        super().__init__()
        self.width, self.height, self.color, self.thick = w, thick, color, thick

    def draw(self):
        self.canv.setStrokeColor(self.color)
        self.canv.setLineWidth(self.thick)
        self.canv.line(0, 0, self.width, 0)


class FlowChart(Flowable):
    """Diagram alur lead: beberapa sumber -> Inbox Lead -> Sales, digambar langsung."""
    def __init__(self, w, sources, hub, outs):
        super().__init__()
        self.width = w
        self.sources, self.hub, self.outs = sources, hub, outs
        self.rowh = 11.4 * mm
        self.gap = 3.4 * mm
        self.height = len(sources) * (self.rowh + self.gap) - self.gap

    def draw(self):
        c = self.canv
        colw = 56 * mm
        hubw = 42 * mm
        outw = self.width - colw - hubw - 22 * mm
        hub_x = colw + 11 * mm
        out_x = hub_x + hubw + 11 * mm
        n = len(self.sources)
        hub_cy = self.height / 2

        # kotak sumber
        for i, (icon, label, tag) in enumerate(self.sources):
            y = self.height - (i + 1) * self.rowh - i * self.gap
            cy = y + self.rowh / 2
            is_new = tag == 'lanjutan'
            bg = AMBER_T if is_new else TINT
            fg = AMBER if is_new else GREEN
            c.setFillColor(colors.white)
            c.setStrokeColor(colors.HexColor('#f0c9a8') if is_new else LINE)
            c.setLineWidth(0.7)
            c.roundRect(0, y, colw, self.rowh, 2.2 * mm, fill=1, stroke=1)
            d = icon_drawing(icon, 12.5, fg)
            renderPDF.draw(d, c, 3.6 * mm, cy - 6.2)
            c.setFont('Sans', 8.8)
            c.setFillColor(INK)
            c.drawString(10.5 * mm, cy - 2.9, label)
            if is_new:
                tw = c.stringWidth('lanjutan', 'Sans-Bold', 6.4)
                c.setFillColor(AMBER_T)
                c.roundRect(colw - tw - 5.2 * mm, cy - 2.6 * mm, tw + 3.4 * mm, 5.2 * mm, 1.4 * mm, fill=1, stroke=0)
                c.setFillColor(AMBER)
                c.setFont('Sans-Bold', 6.4)
                c.drawString(colw - tw - 3.5 * mm, cy - 1.0 * mm, 'lanjutan')
            # garis ke hub
            c.setStrokeColor(colors.HexColor('#b9cdc0'))
            c.setLineWidth(0.8)
            c.setLineCap(1)
            mid = colw + 5.5 * mm
            p = c.beginPath()
            p.moveTo(colw, cy)
            p.lineTo(mid, cy)
            p.lineTo(mid, hub_cy)
            p.lineTo(hub_x, hub_cy)
            c.drawPath(p)

        # hub
        hub_h = 24 * mm
        c.setFillColor(DARK)
        c.roundRect(hub_x, hub_cy - hub_h / 2, hubw, hub_h, 2.6 * mm, fill=1, stroke=0)
        d = icon_drawing(self.hub[0], 14, ACCENT)
        renderPDF.draw(d, c, hub_x + hubw / 2 - 7, hub_cy + 2.2 * mm)
        c.setFillColor(colors.white)
        c.setFont('Sans-Bold', 9.4)
        c.drawCentredString(hub_x + hubw / 2, hub_cy - 1.6 * mm, self.hub[1])
        c.setFillColor(colors.HexColor('#a9c7b3'))
        c.setFont('Sans', 6.9)
        c.drawCentredString(hub_x + hubw / 2, hub_cy - 4.8 * mm, self.hub[2])

        # panah hub -> hasil
        c.setStrokeColor(colors.HexColor('#b9cdc0'))
        c.setLineWidth(0.9)
        c.line(hub_x + hubw, hub_cy, out_x - 2 * mm, hub_cy)
        c.setFillColor(colors.HexColor('#b9cdc0'))
        p = c.beginPath()
        p.moveTo(out_x, hub_cy)
        p.lineTo(out_x - 2.4 * mm, hub_cy + 1.3 * mm)
        p.lineTo(out_x - 2.4 * mm, hub_cy - 1.3 * mm)
        p.close()
        c.drawPath(p, fill=1, stroke=0)

        # hasil
        oh = (len(self.outs) * 10 * mm) + (len(self.outs) - 1) * 2.6 * mm
        oy = hub_cy + oh / 2
        for icon, label in self.outs:
            oy -= 10 * mm
            c.setFillColor(TINT)
            c.setStrokeColor(colors.HexColor('#c6e0d0'))
            c.setLineWidth(0.7)
            c.roundRect(out_x, oy, outw, 10 * mm, 2.2 * mm, fill=1, stroke=1)
            d = icon_drawing(icon, 11, GREEN)
            renderPDF.draw(d, c, out_x + 3 * mm, oy + 5 * mm - 5.5)
            c.setFillColor(DARK)
            c.setFont('Sans-Bold', 8.4)
            c.drawString(out_x + 8.4 * mm, oy + 5 * mm - 2.8, label)
            oy -= 2.6 * mm


class Timeline(Flowable):
    """Garis waktu 4 tahap implementasi."""
    def __init__(self, w, steps):
        super().__init__()
        self.width = w
        self.steps = steps
        self.height = 40 * mm

    def draw(self):
        c = self.canv
        n = len(self.steps)
        colw = self.width / n
        line_y = self.height - 9 * mm
        c.setStrokeColor(colors.HexColor('#c6e0d0'))
        c.setLineWidth(1.4)
        c.setDash(1, 0)
        c.line(colw / 2, line_y, self.width - colw / 2, line_y)
        for i, (title, desc) in enumerate(self.steps):
            cx = colw / 2 + i * colw
            c.setFillColor(GREEN if i == 0 else colors.white)
            c.setStrokeColor(GREEN)
            c.setLineWidth(1.4)
            c.circle(cx, line_y, 3.1 * mm, fill=1, stroke=1)
            c.setFillColor(colors.white if i == 0 else GREEN)
            c.setFont('Sans-Bold', 8)
            c.drawCentredString(cx, line_y - 2.6, str(i + 1))
            c.setFillColor(DARK)
            c.setFont('Sans-Bold', 9.4)
            c.drawCentredString(cx, line_y - 10 * mm, title)
            c.setFillColor(MUTED)
            c.setFont('Sans', 7.9)
            words, lines_out, cur = desc.split(), [], ''
            for word in words:
                t = (cur + ' ' + word).strip()
                if c.stringWidth(t, 'Sans', 7.9) > colw - 7 * mm:
                    lines_out.append(cur)
                    cur = word
                else:
                    cur = t
            lines_out.append(cur)
            for j, ln in enumerate(lines_out[:3]):
                c.drawCentredString(cx, line_y - 14.6 * mm - j * 3.9 * mm, ln)


# ================== Halaman ==================

def cover(canvas, doc):
    c = canvas
    c.saveState()
    c.setFillColor(DARK)
    c.rect(0, 0, W, H, fill=1, stroke=0)
    # kisi halus seperti panel login aplikasi
    c.setStrokeColor(colors.Color(1, 1, 1, 0.055))
    c.setLineWidth(0.5)
    step = 12 * mm
    y = 0
    while y <= H:
        c.line(0, y, W, y); y += step
    x = 0
    while x <= W:
        c.line(x, 0, x, H); x += step
    # noktah aksen
    c.setFillColor(ACCENT)
    for dx, dy, r in [(0.13, 0.88, 1.7), (0.21, 0.83, 1.1), (0.88, 0.70, 1.5), (0.82, 0.64, 1.0)]:
        c.circle(W * dx, H * dy, r * mm, fill=1, stroke=0)

    top = H - 26 * mm
    # logo tiga perusahaan dalam satu kartu putih
    lw, lh = 72 * mm, 17 * mm
    c.setFillColor(colors.white)
    c.roundRect(M, top - lh, lw, lh, 3 * mm, fill=1, stroke=0)
    xs = [M + 10 * mm, M + 34 * mm, M + 58 * mm]
    for name, cx in zip(['bgt.png', 'bnx.png', 'ttl.png'], xs):
        iw, ih = PILImage.open(LOGOS + name).size
        hh = 10.5 * mm
        ww = hh * iw / ih
        c.drawImage(LOGOS + name, cx - ww / 2, top - lh / 2 - hh / 2, width=ww, height=hh, mask='auto')

    yy = top - lh - 30 * mm
    c.setFillColor(colors.HexColor('#a9c7b3'))
    c.setFont('Sans-Bold', 10)
    c.drawString(M, yy, 'U S U L A N   S I S T E M   T E R P A D U')
    yy -= 15 * mm
    c.setFillColor(colors.white)
    c.setFont('Sans-Bold', 37)
    c.drawString(M, yy, 'ERP BINAGROUP')
    yy -= 9.5 * mm
    c.setFont('Sans', 12.5)
    c.setFillColor(colors.HexColor('#cfe3d5'))
    c.drawString(M, yy, 'Satu platform untuk Penjualan, Operasional Lapangan, dan HRD')
    yy -= 7 * mm
    c.setFont('Sans', 9)
    c.setFillColor(colors.HexColor('#8fb49c'))
    c.drawString(M, yy, 'PT Bina Global Transport   ·   PT Binex Logistic   ·   PT Total Trans Logistik')

    # garis + statistik
    yy -= 14 * mm
    c.setStrokeColor(colors.Color(1, 1, 1, 0.22))
    c.setLineWidth(0.8)
    c.line(M, yy, W - M, yy)
    yy -= 13 * mm
    stats = [('4', 'area masalah', 'operasional dijawab'), ('6', 'modul utama', 'saling terhubung'), ('3', 'perusahaan', 'dalam satu sistem')]
    colw = CW / 3
    for i, (num, l1, l2) in enumerate(stats):
        sx = M + i * colw
        if i:
            c.setStrokeColor(colors.Color(1, 1, 1, 0.18))
            c.setLineWidth(0.7)
            c.line(sx - 6 * mm, yy - 3 * mm, sx - 6 * mm, yy + 9 * mm)
        c.setFillColor(ACCENT)
        c.setFont('Sans-Bold', 23)
        c.drawString(sx, yy, num)
        c.setFillColor(colors.white)
        c.setFont('Sans-Bold', 8.6)
        c.drawString(sx + 13 * mm, yy + 3 * mm, l1)
        c.setFillColor(colors.HexColor('#a9c7b3'))
        c.setFont('Sans', 8)
        c.drawString(sx + 13 * mm, yy - 1 * mm, l2)

    # enam modul utama, mengisi bagian tengah cover
    yy -= 28 * mm
    c.setFillColor(colors.HexColor('#8fb49c'))
    c.setFont('Sans-Bold', 8.4)
    c.drawString(M, yy, 'E N A M   M O D U L   U T A M A')
    yy -= 11 * mm
    mods = [('quotation', 'Penjualan', 'customer, pipeline, penawaran'),
            ('visit', 'Kunjungan lapangan', 'check-in GPS dan foto'),
            ('messenger', 'Messenger', 'antar dokumen dan bukti terima'),
            ('campaign', 'Pemasaran', 'blast email dan WhatsApp'),
            ('recruit', 'HRD \u2014 Rekrutmen', 'seleksi pelamar otomatis'),
            ('target', 'Laporan dan kendali', 'target, analisis, jejak audit')]
    colw3 = CW / 3
    for i, (icon, t1, t2) in enumerate(mods):
        col, rw = i % 3, i // 3
        sx = M + col * colw3
        sy = yy - rw * 20 * mm
        c.setFillColor(colors.Color(1, 1, 1, 0.07))
        c.roundRect(sx, sy - 11 * mm, colw3 - 6 * mm, 15 * mm, 2.4 * mm, fill=1, stroke=0)
        d = icon_drawing(icon, 14, ACCENT)
        renderPDF.draw(d, c, sx + 4 * mm, sy - 3.4 * mm)
        c.setFillColor(colors.white)
        c.setFont('Sans-Bold', 8.6)
        c.drawString(sx + 12 * mm, sy - 0.2 * mm, t1)
        c.setFillColor(colors.HexColor('#9cbfa9'))
        c.setFont('Sans', 7.4)
        c.drawString(sx + 12 * mm, sy - 4 * mm, t2)

    # pita bawah: kondisi saat ini
    bh = 56 * mm
    c.setFillColor(DARKER)
    c.rect(0, 0, W, bh, fill=1, stroke=0)
    c.setFillColor(colors.HexColor('#8fb49c'))
    c.setFont('Sans-Bold', 8.4)
    c.drawString(M, bh - 12 * mm, 'KONDISI YANG DIJAWAB SISTEM INI')
    items = [('shield', 'Sistem penjualan lama', 'FoxPro, terbatas dan tidak lengkap'),
             ('visit', 'Kunjungan sales', 'belum ada pelacakan GPS'),
             ('messenger', 'Pengantaran dokumen', 'belum ada penugasan dan jejak'),
             ('recruit', 'Seleksi CV', 'masih dibaca satu per satu')]
    cw4 = CW / 4
    for i, (icon, t1, t2) in enumerate(items):
        sx = M + i * cw4
        iy = bh - 30 * mm
        d = icon_drawing(icon, 16, ACCENT)
        renderPDF.draw(d, c, sx, iy + 8 * mm)
        c.setFillColor(colors.white)
        c.setFont('Sans-Bold', 9.2)
        c.drawString(sx, iy + 2.5 * mm, t1)
        c.setFillColor(colors.HexColor('#a9c7b3'))
        c.setFont('Sans', 8.1)
        # bungkus 2 baris bila perlu
        words, out, cur = t2.split(), [], ''
        for wd in words:
            tt = (cur + ' ' + wd).strip()
            if c.stringWidth(tt, 'Sans', 8.1) > cw4 - 7 * mm:
                out.append(cur); cur = wd
            else:
                cur = tt
        out.append(cur)
        for j, ln in enumerate(out[:2]):
            c.drawString(sx, iy - 1.8 * mm - j * 4 * mm, ln)
    c.restoreState()


def page(canvas, doc):
    canvas.saveState()
    canvas.setStrokeColor(LINE)
    canvas.setLineWidth(0.5)
    canvas.line(M, 12.5 * mm, W - M, 12.5 * mm)
    canvas.setFont('Sans', 7.3)
    canvas.setFillColor(MUTED)
    canvas.drawString(M, 8.6 * mm, 'Usulan Sistem ERP BINAGROUP')
    canvas.drawCentredString(W / 2, 8.6 * mm, 'Rahasia — untuk kalangan internal')
    canvas.drawRightString(W - M, 8.6 * mm, 'Halaman %d' % (doc.page - 1))
    canvas.restoreState()


doc = BaseDocTemplate(OUT, pagesize=A4, leftMargin=M, rightMargin=M, topMargin=M, bottomMargin=16 * mm,
                      title='Usulan Sistem ERP BINAGROUP', author='Tim Pengembang Sistem',
                      subject='Proposal sistem terpadu penjualan, operasional, dan HRD')
doc.addPageTemplates([
    PageTemplate(id='Cover', frames=[Frame(M, 20 * mm, CW, 10 * mm, id='c')], onPage=cover),
    PageTemplate(id='Normal', frames=[Frame(M, 16 * mm, CW, H - M - 16 * mm, id='f', leftPadding=0, rightPadding=0, topPadding=0, bottomPadding=0)], onPage=page),
])

S = [NextPageTemplate('Normal'), Spacer(1, 1), PageBreak()]

# ---------- Halaman 2: ringkasan & masalah ----------
S += [section('1', 'Ringkasan')]
S += [P('<b>ERP BINAGROUP</b> adalah usulan sistem terpadu berbasis web untuk tiga perusahaan Bina Group. '
        'Satu aplikasi mencakup penjualan dan penawaran, kunjungan lapangan dengan GPS, pengantaran dokumen, tiket IT, '
        'pemasaran, rekrutmen HRD, hingga laporan dan jejak audit. Data tiap perusahaan terpisah, sementara karyawan yang '
        'bekerja lintas perusahaan cukup memakai satu akun.', lead)]
S += [Spacer(1, 3 * mm)]
S += [P('Kami mengusulkan membangun sistem ini secara bertahap. Yang kami mohonkan adalah persetujuan untuk mulai membangun dan menjalankan <b>tahap pilot</b> di satu cabang, sebelum diperluas ke seluruh perusahaan.', lead)]
S += [Spacer(1, 7 * mm)]

S += [section('2', 'Dari kondisi sekarang ke kondisi yang diusulkan')]
rows = [[P('Kondisi sekarang', st('th', fontName='Sans-Bold', fontSize=9.2, textColor=colors.white)),
         P('Dengan ERP BINAGROUP', st('th2', fontName='Sans-Bold', fontSize=9.2, textColor=colors.white))]]
pairs = [
    ('Sistem penjualan memakai FoxPro: tampilan lama, data terbatas, sulit dikembangkan.',
     'Customer, pipeline, penawaran, target, dan laporan dalam satu sistem modern yang bisa dibuka dari mana saja.'),
    ('Kunjungan sales ke customer tidak terverifikasi. Laporan hanya lewat pesan.',
     'Check-in wajib di lokasi dengan GPS dan foto kamera, laporan terisi di tempat, atasan melihat hasilnya hari itu juga.'),
    ('Penugasan messenger lewat lisan atau chat, tanpa jejak dan bukti terima.',
     'Tugas antar dokumen terjadwal, tiap titik ditandai, bukti terima diunggah, keterlambatan terlihat.'),
    ('HRD membaca ratusan CV satu per satu untuk tiap lowongan.',
     'Pelamar masuk lewat halaman karier, dinilai otomatis, dan tampil berurutan dari yang paling sesuai.'),
]
for a, b in pairs:
    rows.append([P(a, cardtxt), P('<b>' + b + '</b>', st('ok', fontSize=9.2, leading=13.4, textColor=colors.HexColor('#05602a')))])
t = Table(rows, colWidths=[CW * 0.44, CW * 0.56])
t.setStyle(TableStyle([
    ('BACKGROUND', (0, 0), (0, 0), colors.HexColor('#667085')), ('BACKGROUND', (1, 0), (1, 0), GREEN),
    ('VALIGN', (0, 0), (-1, -1), 'TOP'),
    ('TOPPADDING', (0, 0), (-1, -1), 6.4), ('BOTTOMPADDING', (0, 0), (-1, -1), 6.4),
    ('LEFTPADDING', (0, 0), (-1, -1), 3 * mm), ('RIGHTPADDING', (0, 0), (-1, -1), 3 * mm),
    ('LINEBELOW', (0, 1), (-1, -2), 0.5, LINE),
    ('BOX', (0, 1), (-1, -1), 0.6, LINE),
    ('LINEAFTER', (0, 1), (0, -1), 0.6, LINE),
    ('ROWBACKGROUNDS', (0, 1), (-1, -1), [colors.white, colors.HexColor('#fafcfb')]),
]))
S += [t]
S += [Spacer(1, 7 * mm)]

S += [section('3', 'Yang berubah bagi tiap peran')]
roles = [
    ('customer', 'Sales', 'Satu layar berisi customer, target, agenda kunjungan, dan penawaran yang sedang berjalan. '
                       'Laporan kunjungan diisi langsung di lokasi lewat ponsel.'),
    ('target', 'Supervisor dan Manager', 'Melihat kerja tim secara langsung: siapa berkunjung ke mana, penawaran mana yang menunggu '
                                         'persetujuan, dan target mana yang tertinggal.'),
    ('check', 'Direksi', 'Tidak perlu membuka sistem. Keputusan tetap manual di atas kertas, lalu hasilnya dicatat staf '
                           'lengkap dengan buktinya.'),
]
S += [row_of([card_v(i, t, d, (CW - 2 * 3.5 * mm) / 3) for i, t, d in roles], 3)]
S += [Spacer(1, 7 * mm)]
S += [notebox('Catatan',
              'Modul di halaman berikutnya adalah rencana pembangunan bertahap, bukan daftar fitur yang sudah jadi. Dua hal '
              'yang bergantung pihak lain: pengiriman WhatsApp massal memerlukan nomor WhatsApp Business milik perusahaan, '
              'dan empat jalur calon customer pada bagian "Calon customer masuk dari mana saja" baru diwujudkan pada tahap lanjutan.',
              bg=colors.HexColor('#fbfaf3'), border=colors.HexColor('#e8e2c2'))]

S += [PageBreak()]

# ---------- Halaman 3: modul ----------
S += [section('4', 'Cakupan modul', 'Tujuh area yang saling terhubung dalam satu sistem.')]
# bangun ulang dengan lebar benar
gap = 4.5 * mm
cw2 = (CW - gap) / 2
specs = [
    ('quotation', 'Penjualan', ['Customer dan PIC, impor dari Excel, peringatan dokumen kedaluwarsa',
                                'Pipeline Kanban dengan aturan tahap yang dijaga sistem',
                                'Minta harga ke tim pricing, tanpa lewat chat',
                                'Penawaran: margin otomatis, approval, PDF berkop']),
    ('visit', 'Kunjungan lapangan', ['Check-in GPS dengan foto langsung dari kamera',
                                     'Dibatasi radius lokasi, laporan wajib saat selesai',
                                     'Penandaan otomatis untuk kunjungan mencurigakan',
                                     'Pengajuan koreksi titik lokasi customer']),
    ('messenger', 'Messenger', ['Tugas antar dokumen dengan beberapa titik tujuan',
                                'Penandaan tiba dan selesai, bukti terima diunggah',
                                'Pencatatan gagal antar dan penjadwalan ulang',
                                'Laporan ketepatan waktu per petugas']),
    ('campaign', 'Pemasaran', ['Blast email dan WhatsApp dengan audiens dari filter',
                               'Kuota harian dan persetujuan sebelum kirim',
                               'Pelacakan terkirim, dibaca, dan dibalas',
                               'Kotak Masuk WhatsApp terpusat']),
    ('recruit', 'HRD — Rekrutmen', ['Halaman karier per perusahaan (binex, total, biptrans)',
                                        'Penilaian pelamar otomatis, urut paling sesuai',
                                        'Impor pelamar dari Jobstreet',
                                        'Lembar rekomendasi untuk ditandatangani direksi']),
    ('target', 'Laporan dan kendali', ['Dashboard, target per sales, analisis menang dan kalah',
                                       'Pengingat customer yang berhenti order',
                                       'Hak akses per jabatan dan cabang',
                                       'Jejak audit: siapa mengubah apa dan kapan']),
    ('ticket', 'Tiket IT', ['Karyawan melapor kendala, staf IT menerima dan mengerjakan',
                            'Prioritas, batas waktu respons, dan penyelesaian',
                            'Kunjungan IT ke cabang lain dengan check-in GPS saat tiba',
                            'Laporan waktu respons dan penyelesaian per staf']),
]
built = [card(i, t, l, cw2) for i, t, l in specs]
if len(built) % 2:
    built.append('')
for i in range(0, len(built), 2):
    row = Table([built[i:i + 2]], colWidths=[cw2, cw2])
    row.setStyle(TableStyle([('LEFTPADDING', (0, 0), (0, 0), 0), ('LEFTPADDING', (1, 0), (1, 0), gap),
                             ('RIGHTPADDING', (0, 0), (-1, -1), 0), ('TOPPADDING', (0, 0), (-1, -1), 0),
                             ('BOTTOMPADDING', (0, 0), (-1, -1), gap), ('VALIGN', (0, 0), (-1, -1), 'TOP')]))
    S += [row]

S += [Spacer(1, 2 * mm)]
S += [P('Keamanan dan kendali, berlaku di semua modul', st('h3', fontName='Sans-Bold', fontSize=11, leading=14, textColor=DARK))]
S += [Spacer(1, 3 * mm)]
S += [chips([
    ('shield', 'Hak akses per jabatan', 'Sales hanya melihat data miliknya; supervisor dan manager melihat cabangnya.'),
    ('company', 'Data tiap perusahaan terpisah', 'Customer, penawaran, dan pelamar tidak tercampur antarperusahaan.'),
    ('bell', 'Jejak audit', 'Tercatat siapa mengubah apa dan kapan, termasuk aktivitas pengguna.'),
])]

S += [PageBreak()]

# ---------- Halaman 4: alur lead ----------
S += [section('5', 'Calon customer masuk dari mana saja', 'Semua jalur bermuara ke satu tempat, lalu dibagikan ke sales.')]
S += [FlowChart(CW,
                [('users', 'Diinput sales atau admin', 'awal'),
                 ('customer', 'Impor dari Excel', 'awal'),
                 ('lead_web', 'Formulir di website', 'lanjutan'),
                 ('chat', 'Live chat website', 'lanjutan'),
                 ('mail', 'Email masuk', 'lanjutan'),
                 ('whatsapp', 'Chat WhatsApp', 'lanjutan')],
                ('inquiry', 'Inbox Lead', 'satu antrean terpusat'),
                [('check', 'Dicek duplikat'), ('users', 'Ditugaskan ke sales'), ('bell', 'SLA berjalan')])]
S += [Spacer(1, 5 * mm)]
S += [P('Keenam jalur direncanakan dibangun bertahap. Input manual dan impor Excel dibangun lebih dulu sebagai fondasi; '
        'jalur bertanda <b>lanjutan</b> menyusul, dimulai dari formulir website, lalu WhatsApp, email, dan live chat.', small)]

S += [Spacer(1, 8 * mm)]
S += [section('6', 'Keputusan direksi tetap di luar aplikasi', 'Direksi tidak perlu membuka sistem.')]
steps = [('shield', 'HRD menyaring', 'Sistem menilai pelamar, HRD memilih kandidat terbaik.'),
         ('doc_sign', 'Lembar dicetak', 'Daftar kandidat terbaik dicetak dari sistem.'),
         ('check', 'Direksi memutuskan', 'Tanda tangan di atas kertas, seperti biasa.'),
         ('bell', 'HRD mencatat', 'Hasil dan foto lembar disimpan sebagai bukti.')]
cw4 = (CW - 3 * 3.5 * mm) / 4
S += [row_of([card_v(i, t1, t2, cw4) for i, t1, t2 in steps], 4)]
S += [Spacer(1, 3 * mm)]
S += [P('Kandidat hanya bisa masuk tahap penawaran kerja atau diterima setelah keputusan direksi dicatat, sehingga tidak ada '
        'yang lolos tanpa persetujuan.', small)]
S += [Spacer(1, 8 * mm)]
S += [notebox('Contoh satu alur penuh (setelah sistem ini dibangun)',
              'Calon customer mengisi formulir di website pukul 09.00 → masuk Inbox Lead dan supervisor menerima notifikasi '
              '→ ditugaskan ke sales pukul 09.15 → sales menjadwalkan kunjungan, check-in di lokasi dengan GPS dan foto '
              '→ laporan kunjungan terisi di tempat → sales meminta harga ke tim pricing → penawaran dibuat, margin '
              'dicek otomatis, PDF berkop terkirim ke customer → status pipeline berpindah sendiri saat customer menerima. '
              'Seluruh langkah itu tercatat pada satu halaman customer.')]

S += [PageBreak()]

# ---------- Halaman 5: rencana, kebutuhan, keputusan ----------
S += [section('7', 'Rencana penerapan')]
S += [Timeline(CW, [('Perancangan', 'Menyepakati rincian tiap modul, server, domain HTTPS, dan hak akses.'),
                    ('Pembangunan & Pilot', 'Modul dibangun bertahap, langsung dipakai satu cabang untuk pekerjaan nyata.'),
                    ('Peluncuran', 'Diperluas ke seluruh cabang dan perusahaan.'),
                    ('Penyempurnaan', 'Evaluasi bersama dan penambahan fitur.')])]
S += [Spacer(1, 2 * mm)]
S += [P('Lama tiap tahap disusun bersama setelah lingkup pilot disepakati.', small)]
S += [Spacer(1, 7 * mm)]

S += [section('8', 'Yang perlu disiapkan')]
need = [
    ('company', 'Server dan domain', 'Server aplikasi dengan <b>HTTPS</b>. Wajib agar kamera, GPS, dan pemasangan di layar utama ponsel berfungsi.'),
    ('mail', 'Email perusahaan', 'Untuk notifikasi, lupa kata sandi, dan pengiriman penawaran ke customer.'),
    ('whatsapp', 'WhatsApp Business', 'Hanya untuk blast dan Kotak Masuk WhatsApp. Modul lain tidak bergantung padanya.'),
    ('users', 'Penanggung jawab', 'Satu administrator sistem dan perwakilan tiap fungsi untuk pilot dan pelatihan.'),
]
S += [row_of([card_v(i, t, d, cw4) for i, t, d in need], 4)]
S += [Spacer(1, 3 * mm)]
S += [P('Rincian biaya server dan layanan pihak ketiga disampaikan terpisah setelah lingkup disepakati.', small)]
S += [Spacer(1, 8 * mm)]

# Permohonan keputusan
ask_inner = stack([
    P('Permohonan keputusan', st('ask_h', fontName='Sans-Bold', fontSize=13, leading=16, textColor=colors.white)),
    Spacer(1, 2.5 * mm),
    P('Kami memohon persetujuan untuk mulai <b>membangun sistem ini</b>, diawali tahap pilot pada satu cabang, dengan penunjukan '
      'penanggung jawab dan jadwal pelatihan. Hasil pilot dievaluasi bersama sebelum pembangunan diperluas ke seluruh perusahaan.',
      st('ask_b', fontSize=9.6, leading=14, textColor=colors.HexColor('#dcebe1'))),
], CW - 14 * mm)
ask = Table([[ask_inner]], colWidths=[CW])
ask.setStyle(TableStyle([('BACKGROUND', (0, 0), (-1, -1), DARK), ('LEFTPADDING', (0, 0), (-1, -1), 7 * mm),
                         ('RIGHTPADDING', (0, 0), (-1, -1), 7 * mm), ('TOPPADDING', (0, 0), (-1, -1), 6 * mm),
                         ('BOTTOMPADDING', (0, 0), (-1, -1), 6 * mm), ('ROUNDEDCORNERS', [6, 6, 6, 6])]))
S += [ask]
S += [Spacer(1, 18 * mm)]

sign = Table([[P('Diajukan oleh', small), '', P('Disetujui oleh', small)],
              ['', '', ''],
              [P('<b>Tim Pengembang Sistem</b>', body), '', P('<b>Direksi Bina Group</b>', body)],
              [P('Tanggal: ________________', small), '', P('Tanggal: ________________', small)]],
             colWidths=[CW * 0.42, CW * 0.16, CW * 0.42], rowHeights=[6 * mm, 16 * mm, 6 * mm, 7 * mm])
sign.setStyle(TableStyle([('LINEABOVE', (0, 2), (0, 2), 0.8, INK), ('LINEABOVE', (2, 2), (2, 2), 0.8, INK),
                          ('LEFTPADDING', (0, 0), (-1, -1), 0), ('RIGHTPADDING', (0, 0), (-1, -1), 0),
                          ('TOPPADDING', (0, 2), (-1, 2), 2 * mm), ('VALIGN', (0, 0), (-1, -1), 'TOP')]))
S += [sign]

doc.build(S)
print('selesai:', OUT)
