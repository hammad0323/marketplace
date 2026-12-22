# Generates the book category SVGs in assets/images/categories/books/ (python3 tools/book-category-art.py assets/images/categories/books)
import os, sys
out = sys.argv[1]
def doc(inner, bg):
    return ('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 400 300" width="400" height="300">'
            f'<rect width="400" height="300" rx="28" fill="{bg}"/>'
            '<ellipse cx="200" cy="262" rx="130" ry="12" fill="#0f172a" opacity=".08"/>' + inner + '</svg>')
def books_stack(cols):
    s = ''
    ys = [222, 194, 166]
    for i, (c, y) in enumerate(zip(cols, ys)):
        x = 92 + (i % 2) * 14
        s += f'<rect x="{x}" y="{y}" width="190" height="28" rx="6" fill="{c}"/><rect x="{x+156}" y="{y+5}" width="26" height="18" rx="3" fill="#fff" opacity=".85"/><rect x="{x+12}" y="{y+11}" width="90" height="5" rx="2.5" fill="#fff" opacity=".45"/>'
    return s
PAL = ['#ef4444','#f97316','#eab308','#22c55e','#14b8a6','#3b82f6','#8b5cf6','#ec4899','#0ea5e9','#10b981','#6366f1','#f43f5e']
BG  = ['#fef2f2','#fff7ed','#fefce8','#f0fdf4','#f0fdfa','#eff6ff','#f5f3ff','#fdf2f8','#f0f9ff','#ecfdf5','#eef2ff','#fff1f2']
def class_svg(n):
    c = PAL[(n-1) % 12]; bg = BG[(n-1) % 12]
    others = [PAL[(n+2) % 12], PAL[(n+5) % 12], c]
    badge = (f'<circle cx="290" cy="92" r="66" fill="{c}"/><circle cx="290" cy="92" r="66" fill="none" stroke="#fff" stroke-width="6" opacity=".55"/>'
             f'<text x="290" y="58" text-anchor="middle" font-family="Segoe UI,Arial,sans-serif" font-size="15" font-weight="700" fill="#fff" letter-spacing="3">CLASS</text>'
             f'<text x="290" y="{118 if n<10 else 114}" text-anchor="middle" font-family="Poppins,Segoe UI,Arial,sans-serif" font-size="{70 if n<10 else 58}" font-weight="800" fill="#fff">{n}</text>')
    return doc(books_stack(others) + badge, bg)
def subj(name):
    T = 'font-family="Segoe UI,Arial,sans-serif" font-weight="800"'
    if name == 'english':
        inner = ('<path d="M200 90 Q150 70 90 82 V226 Q150 214 200 234 Z" fill="#3b82f6"/><path d="M200 90 Q250 70 310 82 V226 Q250 214 200 234 Z" fill="#2563eb"/>'
                 '<path d="M200 96 Q154 78 100 88 V216 Q154 206 200 224 Z" fill="#fff"/><path d="M200 96 Q246 78 300 88 V216 Q246 206 200 224 Z" fill="#fff"/>'
                 f'<text x="150" y="172" text-anchor="middle" {T} font-size="56" fill="#1d4ed8">Aa</text><text x="250" y="172" text-anchor="middle" {T} font-size="44" fill="#ef4444">Bb</text>'), '#eff6ff'
    elif name == 'urdu':
        inner = ('<path d="M200 90 Q150 70 90 82 V226 Q150 214 200 234 Z" fill="#16a34a"/><path d="M200 90 Q250 70 310 82 V226 Q250 214 200 234 Z" fill="#15803d"/>'
                 '<path d="M200 96 Q154 78 100 88 V216 Q154 206 200 224 Z" fill="#fff"/><path d="M200 96 Q246 78 300 88 V216 Q246 206 200 224 Z" fill="#fff"/>'
                 f'<text x="150" y="176" text-anchor="middle" font-family="Noto Nastaliq Urdu,Jameel Noori Nastaleeq,Segoe UI,Arial,sans-serif" font-size="46" font-weight="700" fill="#15803d">اردو</text>'
                 f'<text x="250" y="174" text-anchor="middle" font-family="Segoe UI,Arial,sans-serif" font-size="42" font-weight="700" fill="#f59e0b">ا ب</text>'), '#f0fdf4'
    elif name == 'math':
        tiles = [('+','#ef4444',110,70),('−','#3b82f6',210,70),('×','#f59e0b',110,160),('÷','#22c55e',210,160)]
        inner = ''.join(f'<rect x="{x}" y="{y}" width="80" height="80" rx="18" fill="{c}"/><text x="{x+40}" y="{y+58}" text-anchor="middle" {T} font-size="58" fill="#fff">{s}</text>' for s,c,x,y in tiles), '#fff7ed'
    elif name == 'science':
        inner = ('<path d="M168 70 h44 v52 l54 96 q8 18 -12 22 h-128 q-20 -4 -12 -22 l54 -96 z" fill="#e0f2fe" stroke="#0284c7" stroke-width="6" stroke-linejoin="round"/>'
                 '<path d="M140 196 l30 -52 h40 l30 52 q6 14 -10 16 h-80 q-16 -2 -10 -16 z" fill="#22c55e"/><circle cx="178" cy="182" r="7" fill="#fff"/><circle cx="204" cy="196" r="5" fill="#fff"/>'
                 '<rect x="160" y="62" width="60" height="14" rx="6" fill="#0284c7"/>'
                 '<g transform="translate(300 100)" fill="none" stroke="#8b5cf6" stroke-width="5"><ellipse rx="44" ry="16"/><ellipse rx="44" ry="16" transform="rotate(60)"/><ellipse rx="44" ry="16" transform="rotate(-60)"/></g><circle cx="300" cy="100" r="9" fill="#8b5cf6"/>'), '#f0f9ff'
    elif name == 'social':
        inner = ('<circle cx="200" cy="140" r="86" fill="#38bdf8"/>'
                 '<path d="M150 90 q20 -10 40 4 q10 14 -6 26 q-18 6 -14 24 q-20 4 -30 -16 q-8 -22 10 -38z" fill="#22c55e"/>'
                 '<path d="M226 78 q30 6 44 34 q-12 6 -26 0 q-8 16 6 30 q-4 20 -24 24 q-14 -18 -6 -38 q-12 -20 6 -50z" fill="#22c55e"/>'
                 '<path d="M176 182 q22 -6 34 10 q-2 22 -24 30 q-14 -14 -10 -40z" fill="#22c55e"/>'
                 '<ellipse cx="200" cy="140" rx="86" ry="86" fill="none" stroke="#0369a1" stroke-width="5"/>'
                 '<rect x="194" y="226" width="12" height="22" fill="#64748b"/><rect x="160" y="246" width="80" height="12" rx="6" fill="#475569"/>'), '#f0fdfa'
    elif name == 'islamiyat':
        inner = ('<rect x="110" y="150" width="180" height="96" rx="6" fill="#0f766e"/><path d="M130 150 q70 -110 140 0z" fill="#14b8a6"/>'
                 '<rect x="186" y="186" width="28" height="60" rx="14" fill="#ccfbf1"/><rect x="84" y="96" width="18" height="150" rx="4" fill="#0f766e"/><path d="M84 96 l9 -26 l9 26z" fill="#14b8a6"/>'
                 '<rect x="298" y="96" width="18" height="150" rx="4" fill="#0f766e"/><path d="M298 96 l9 -26 l9 26z" fill="#14b8a6"/>'
                 '<path d="M226 56 a26 26 0 1 0 22 40 a20 20 0 1 1 -22 -40z" fill="#f59e0b"/><path d="M262 60 l4 10 l11 1 l-8 7 l3 11 l-10 -6 l-10 6 l3 -11 l-8 -7 l11 -1z" fill="#f59e0b"/>'), '#f0fdfa'
    elif name == 'computer':
        inner = ('<rect x="96" y="66" width="208" height="138" rx="12" fill="#1e293b"/><rect x="108" y="78" width="184" height="114" rx="6" fill="#38bdf8"/>'
                 '<rect x="122" y="94" width="70" height="10" rx="5" fill="#fff" opacity=".85"/><rect x="122" y="114" width="110" height="10" rx="5" fill="#fff" opacity=".6"/><rect x="122" y="134" width="90" height="10" rx="5" fill="#fff" opacity=".6"/>'
                 '<rect x="240" y="130" width="38" height="44" rx="6" fill="#f59e0b"/><rect x="184" y="204" width="32" height="20" fill="#334155"/><rect x="140" y="222" width="120" height="12" rx="6" fill="#334155"/>'
                 '<rect x="112" y="240" width="176" height="18" rx="6" fill="#64748b"/>'), '#f8fafc'
    elif name == 'guide':
        inner = ('<rect x="112" y="80" width="150" height="170" rx="10" fill="#f59e0b"/><rect x="112" y="80" width="20" height="170" fill="#d97706"/>'
                 '<rect x="146" y="112" width="96" height="52" rx="8" fill="#fff"/>'
                 f'<text x="194" y="146" text-anchor="middle" {T} font-size="22" fill="#b45309">GUIDE</text>'
                 '<circle cx="290" cy="110" r="38" fill="#fde047"/><rect x="278" y="146" width="24" height="22" rx="4" fill="#94a3b8"/><path d="M290 88 v22 l-10 10 M290 110 l10 10" stroke="#ca8a04" stroke-width="5" fill="none" stroke-linecap="round"/>'
                 '<path d="M290 52 v-14 M330 70 l10 -10 M250 70 l-10 -10" stroke="#facc15" stroke-width="6" stroke-linecap="round"/>'), '#fffbeb'
    elif name == 'practical':
        inner = ('<rect x="96" y="86" width="150" height="164" rx="10" fill="#6366f1"/><rect x="96" y="86" width="20" height="164" fill="#4f46e5"/>'
                 '<rect x="130" y="118" width="96" height="10" rx="5" fill="#fff" opacity=".8"/><rect x="130" y="140" width="76" height="10" rx="5" fill="#fff" opacity=".6"/><rect x="130" y="162" width="86" height="10" rx="5" fill="#fff" opacity=".6"/>'
                 '<path d="M268 92 h36 v44 l40 72 q6 14 -10 16 h-96 q-16 -2 -10 -16 l40 -72 z" fill="#e0e7ff" stroke="#4338ca" stroke-width="6" stroke-linejoin="round"/>'
                 '<path d="M248 196 l22 -40 h32 l22 40 q4 10 -8 12 h-60 q-12 -2 -8 -12z" fill="#ec4899"/><circle cx="280" cy="186" r="6" fill="#fff"/>'), '#eef2ff'
    elif name == 'papers':
        inner = ('<rect x="150" y="66" width="150" height="190" rx="10" fill="#cbd5e1" transform="rotate(8 225 160)"/>'
                 '<rect x="110" y="62" width="150" height="190" rx="10" fill="#fff" stroke="#94a3b8" stroke-width="4"/>'
                 '<rect x="130" y="88" width="80" height="10" rx="5" fill="#0f766e"/>'
                 + ''.join(f'<rect x="150" y="{y}" width="{w}" height="8" rx="4" fill="#cbd5e1"/>' for y, w in [(120, 90), (152, 76), (184, 90), (216, 64)])
                 + '<path d="M128 120 l6 6 l10 -12 M128 152 l6 6 l10 -12" stroke="#16a34a" stroke-width="5" fill="none" stroke-linecap="round"/>'
                 f'<text x="137" y="196" text-anchor="middle" {T} font-size="26" fill="#ef4444">?</text><text x="137" y="228" text-anchor="middle" {T} font-size="26" fill="#ef4444">?</text>'
                 '<circle cx="292" cy="214" r="34" fill="#16a34a"/><path d="M276 214 l11 11 l21 -24" stroke="#fff" stroke-width="8" fill="none" stroke-linecap="round" stroke-linejoin="round"/>'), '#f0fdf4'
    elif name == 'reference':
        inner = (books_stack(['#0ea5e9', '#f43f5e', '#8b5cf6'])
                 + '<circle cx="290" cy="110" r="46" fill="#e0f2fe" stroke="#0369a1" stroke-width="10"/><rect x="316" y="148" width="18" height="60" rx="8" fill="#0369a1" transform="rotate(-40 325 178)"/>'
                 f'<text x="290" y="124" text-anchor="middle" {T} font-size="40" fill="#0369a1">A</text>'), '#f0f9ff'
    elif name == 'textbooks':
        inner = (books_stack(['#16a34a', '#0f766e', '#22c55e'])
                 + '<rect x="230" y="56" width="110" height="80" rx="12" fill="#0f766e"/>'
                 f'<text x="285" y="106" text-anchor="middle" {T} font-size="30" fill="#fff">STB</text>'
                 '<path d="M270 136 l15 18 l15 -18z" fill="#0f766e"/>'), '#ecfdf5'
    elif name == 'matric':
        inner = (books_stack(['#3b82f6', '#f59e0b', '#ef4444'])
                 + '<path d="M290 60 l78 32 l-78 32 l-78 -32z" fill="#1f2933"/><path d="M246 110 v34 q44 24 88 0 v-34 l-44 18z" fill="#334155"/>'
                 '<path d="M352 100 v44" stroke="#f59e0b" stroke-width="5"/><circle cx="352" cy="148" r="8" fill="#f59e0b"/>'
                 f'<text x="130" y="110" text-anchor="middle" {T} font-size="48" fill="#1f2933">9–12</text>'), '#fefce8'
    return doc(*inner)
os.makedirs(out, exist_ok=True)
for n in range(1, 13):
    open(f'{out}/class-{n}.svg', 'w').write(class_svg(n))
for s in ['english','urdu','math','science','social','islamiyat','computer','guide','practical','papers','reference','textbooks','matric']:
    open(f'{out}/{s}.svg', 'w').write(subj(s))
print(len(os.listdir(out)), 'files')
