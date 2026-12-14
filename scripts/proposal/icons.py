"""
Ikon garis (stroke-based) diambil persis dari path SVG menu sidebar aplikasi, supaya proposal
terasa konsisten dengan produk aslinya. Dirender lewat svglib -> ReportLab Drawing, lalu diwarnai ulang.
"""
import io
from svglib.svglib import svg2rlg
from reportlab.graphics.shapes import Drawing, Group
from reportlab.graphics import renderPDF

ICONS = {
    'dashboard': 'M4 13h6V4H4zM14 20h6v-9h-6zM4 20h6v-3H4zM14 7h6V4h-6z',
    'customer': 'M4 20V6l8-3v17M12 9l8 2v9M3 20h18M8 9v.01M8 13v.01M8 17v.01M16 14v.01M16 17v.01',
    'pipeline': 'M4 4h4v16H4zM10 4h4v10h-4zM16 4h4v13h-4z',
    'inquiry': 'M4 4h16v12H8l-4 4zM8 9h8M8 12h5',
    'quotation': 'M6 3h8l4 4v14H6zM14 3v4h4M9 12h6M9 16h6',
    'visit': 'M12 21s-7-6.2-7-11a7 7 0 0114 0c0 4.8-7 11-7 11zM12 12.5a2.5 2.5 0 100-5 2.5 2.5 0 000 5z',
    'messenger': 'M3 7h12v9H3zM15 10h4l2 3v3h-6M7 19a2 2 0 100-4 2 2 0 000 4zM17 19a2 2 0 100-4 2 2 0 000 4z',
    'ticket': 'M14.7 6.3a4 4 0 00-5.4 5.4L3 18l3 3 6.3-6.3a4 4 0 005.4-5.4l-2.5 2.5-2.3-.7-.7-2.3z',
    'campaign': 'M21 3L3 10l7 3 3 7zM10 13l5-5',
    'whatsapp': 'M4 20l1.5-4.5A8 8 0 1112 20a8 8 0 01-3.6-.9z',
    'task': 'M4 4h16v16H4zM8 12l3 3 5-6',
    'target': 'M12 21a9 9 0 100-18 9 9 0 000 18zM12 16a4 4 0 100-8 4 4 0 000 8zM12 12v.01',
    'recruit': 'M16 11a4 4 0 100-8 4 4 0 000 8zM3 21v-1a6 6 0 016-6h2a6 6 0 016 6v1M19 8v6M22 11h-6',
    'company': 'M3 21h18M5 21V5h8v16M13 9h6v12M8 9v.01M8 13v.01M8 17v.01M16 13v.01M16 17v.01',
    'users': 'M12 3l8 3v6c0 4.5-3.2 8-8 9-4.8-1-8-4.5-8-9V6zM9 12l2 2 4-4',
    'settings': 'M12 15a3 3 0 100-6 3 3 0 000 6zM19.4 15a1.7 1.7 0 00.3 1.8l.1.1a2 2 0 01-2.8 2.8l-.1-.1a1.7 1.7 0 00-1.8-.3 1.7 1.7 0 00-1 1.5V21a2 2 0 01-4 0v-.1a1.7 1.7 0 00-1.1-1.5 1.7 1.7 0 00-1.8.3l-.1.1a2 2 0 01-2.8-2.8l.1-.1a1.7 1.7 0 00.3-1.8 1.7 1.7 0 00-1.5-1H3a2 2 0 010-4h.1a1.7 1.7 0 001.5-1.1 1.7 1.7 0 00-.3-1.8l-.1-.1a2 2 0 012.8-2.8l.1.1a1.7 1.7 0 001.8.3H9a1.7 1.7 0 001-1.5V3a2 2 0 014 0v.1a1.7 1.7 0 001 1.5 1.7 1.7 0 001.8-.3l.1-.1a2 2 0 012.8 2.8l-.1.1a1.7 1.7 0 00-.3 1.8V9a1.7 1.7 0 001.5 1H21a2 2 0 010 4h-.1a1.7 1.7 0 00-1.5 1z',
    'bell': 'M6 17V11a6 6 0 0112 0v6l2 2H4zM10 21h4',
    'lead_web': 'M12 2a10 10 0 100 20 10 10 0 000-20zM2 12h20M12 2a15 15 0 014 10 15 15 0 01-4 10 15 15 0 01-4-10 15 15 0 014-10z',
    'chat': 'M4 4h16v12H8l-4 4zM8 9h8M8 12h5',
    'mail': 'M4 5h16v14H4zM4 6l8 7 8-7',
    'check': 'M4 10.5l4 4 8-9',
    'shield': 'M12 3l8 3v6c0 4.5-3.2 8-8 9-4.8-1-8-4.5-8-9V6z',
    'doc_sign': 'M6 3h8l4 4v14H6zM14 3v4h4M9 13h6M9 17h3',
    'phone': 'M3 7h12v9H3zM15 10h4l2 3v3h-6',
}


def _build(path_d: str) -> Drawing:
    svg = f'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="24" height="24">' \
          f'<path d="{path_d}" fill="none" stroke="#000000" stroke-width="1.9" ' \
          f'stroke-linecap="round" stroke-linejoin="round"/></svg>'
    return svg2rlg(io.BytesIO(svg.encode('utf-8')))


def icon_drawing(name: str, size: float, color) -> Drawing:
    """Drawing 24x24 di-skalakan ke `size` pt, diwarnai `color` (warna garis)."""
    base = _build(ICONS[name])
    scale = size / 24.0
    d = Drawing(size, size)
    g = Group(base)
    g.scale(scale, scale)
    d.add(g)
    _recolor(d, color)
    return d


def _recolor(node, color):
    if hasattr(node, 'strokeColor') and node.strokeColor is not None:
        node.strokeColor = color
    if hasattr(node, 'fillColor') and node.fillColor is not None and getattr(node, 'fillColor').alpha != 0:
        pass
    contents = getattr(node, 'contents', None) or getattr(node, 'getContents', lambda: [])()
    for child in contents:
        _recolor(child, color)
