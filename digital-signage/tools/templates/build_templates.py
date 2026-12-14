#!/usr/bin/env python3
"""
Builds The Hashir built-in signage template library.

  python3 tools/templates/build_templates.py

Writes:
  database/2027_01_signage_templates.sql   (INSERT ... ON DUPLICATE KEY UPDATE, re-runnable)
  tools/templates/out/templates.json       (used to render the gallery thumbnails)

Thumbnails: node tools/templates/render_thumbnails.js (needs the local PHP
server, see tools/templates/README.md).

Every template is a version-2 design document (see display_api/lib/designs.php).
Live mosque data comes from fields such as {{mosque.name}} and from the
prayer_table / prayer_cards / jummah / feed elements, so nothing that is in
the database is typed into a template.
"""
import json
import os

ROOT = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
ART = '/display/assets/art/'

# --------------------------------------------------------------- palette
TEAL = '#015957'
TEAL_DARK = '#013433'
GOLD = '#E9B949'
GOLD_DEEP = '#B97A1E'
WHITE = '#FFFFFF'
MUTED = 'rgba(255,255,255,0.62)'
CARD = 'rgba(0,0,0,0.18)'
CARD_LIGHT = 'rgba(255,255,255,0.07)'
MINT = '#5FD4C4'
INK = '#0B3533'

TEMPLATES = []


class T:
    """One template under construction."""

    def __init__(self, key, name, category, orientation='landscape', description='', tags=(), sort=0):
        self.key = key
        self.name = name
        self.category = category
        self.orientation = orientation
        self.w, self.h = (1920, 1080) if orientation == 'landscape' else (1080, 1920)
        self.description = description
        self.tags = list(tags)
        self.sort = sort
        self.bg = {'type': 'color', 'color': TEAL}
        self.settings = {'time_format': '12ampm'}
        self.elements = []
        TEMPLATES.append(self)

    def background(self, **bg):
        self.bg = bg
        return self

    def add(self, type_, name, x, y, w, h, props, **extra):
        el = {'id': 'e%d' % (len(self.elements) + 1), 'type': type_, 'name': name,
              'x': x, 'y': y, 'w': w, 'h': h, 'rotation': extra.pop('rotation', 0),
              'opacity': extra.pop('opacity', 1), 'locked': extra.pop('locked', False), 'hidden': False,
              'props': props}
        el.update(extra)
        self.elements.append(el)
        return el

    # ---- element helpers -------------------------------------------------
    def text(self, name, x, y, w, h, text, size=48, color=WHITE, weight=400, font='Poppins', align='left', **p):
        props = {'text': text, 'font_family': font, 'font_size': size, 'font_weight': weight, 'color': color,
                 'align': align, 'valign': p.pop('valign', 'middle'), 'line_height': p.pop('line_height', 1.2)}
        props.update(p)
        return self.add('text', name, x, y, w, h, props)

    def rect(self, name, x, y, w, h, fill, radius=0, **p):
        props = {'shape': p.pop('shape', 'rect'), 'fill': fill, 'radius': radius}
        props.update(p)
        return self.add('shape', name, x, y, w, h, props)

    def icon(self, name, x, y, w, h, icon, color=GOLD, **p):
        props = {'icon': icon, 'color': color}
        props.update(p)
        return self.add('icon', name, x, y, w, h, props, opacity=p.pop('opacity', 1))

    def image(self, name, x, y, w, h, src='', **p):
        props = {'src': src, 'fit': p.pop('fit', 'cover'), 'radius': p.pop('radius', 0)}
        props.update(p)
        return self.add('image', name, x, y, w, h, props)

    def cards(self, x, y, w, h, **p):
        props = {'font_size': 44, 'gap': 14, 'card_bg': CARD_LIGHT, 'highlight_bg': GOLD, 'highlight_color': INK,
                 'text_color': WHITE, 'muted_color': MUTED, 'card_radius': 16, 'show_sunrise': True,
                 'show_iqamah': True, 'show_arabic': True, 'highlight': 'next'}
        props.update(p)
        return self.add('prayer_cards', 'Prayer times', x, y, w, h, props)

    def table(self, x, y, w, h, **p):
        props = {'font_size': 38, 'row_gap': 12, 'row_bg': 'rgba(255,255,255,0.06)', 'highlight_bg': GOLD,
                 'highlight_color': INK, 'text_color': WHITE, 'muted_color': MUTED, 'iqamah_color': MINT,
                 'row_radius': 12, 'show_sunrise': True, 'show_iqamah': True, 'show_arabic': True,
                 'show_header': True, 'highlight': 'next', 'time_col_width': 26}
        props.update(p)
        return self.add('prayer_table', 'Prayer timetable', x, y, w, h, props)

    def jummah(self, x, y, w, h, **p):
        props = {'font_size': 40, 'gap': 16, 'card_bg': CARD_LIGHT, 'text_color': WHITE, 'muted_color': MUTED,
                 'accent_color': GOLD, 'card_radius': 16, 'show_imam': True}
        props.update(p)
        return self.add('jummah', "Jumu'ah times", x, y, w, h, props)

    def feed(self, name, x, y, w, h, source, title, icon='bullhorn', **p):
        props = {'source': source, 'title': title, 'icon': icon, 'title_size': 40, 'item_title_size': 40,
                 'body_size': 28, 'title_color': WHITE, 'accent_color': GOLD, 'text_color': 'rgba(255,255,255,0.85)',
                 'muted_color': MUTED, 'interval_seconds': 8, 'show_counter': True, 'layout': 'rotate',
                 'empty_text': 'Nothing to show right now.'}
        props.update(p)
        return self.add('feed', name, x, y, w, h, props)

    def ticker(self, x, y, w, h, text, **p):
        props = {'text': text, 'font_family': 'Poppins', 'font_size': 34, 'font_weight': 600, 'color': WHITE,
                 'speed': 110, 'separator': '   ✦   '}
        props.update(p)
        return self.add('ticker', 'Scrolling ticker', x, y, w, h, props)

    def qr(self, name, x, y, w, h, data, **p):
        props = {'data': data, 'color': '#0B3533', 'bg_color': WHITE, 'margin': 2, 'radius': 0}
        props.update(p)
        return self.add('qr', name, x, y, w, h, props)

    # ---- composite blocks ---------------------------------------------
    def header(self, y=40, x=60, right=None, name_size=64, addr_size=28, clock=True, color=WHITE, muted=MUTED, gold=GOLD):
        right = right if right is not None else self.w - 60
        self.text('Mosque name', x, y, 1000 if self.orientation == 'landscape' else 640, name_size * 1.3,
                  '{{mosque.name}}', size=name_size, weight=700, color=color, shrink=True)
        self.text('Address', x, y + name_size * 1.3, 1000 if self.orientation == 'landscape' else 640, addr_size * 1.5,
                  '{{mosque.address}}', size=addr_size, color=muted)
        if clock:
            self.text('Time', right - 560, y - 6, 560, 90, '{{time}}', size=72, weight=700, color=color, align='right')
            self.text('Date', right - 560, y + 84, 560, 38, '{{date}}', size=26, color=muted if muted != MUTED else 'rgba(255,255,255,0.8)', align='right')
            self.text('Hijri date', right - 560, y + 120, 560, 38, '{{hijri}}', size=26, weight=600, color=gold, align='right')

    def next_prayer(self, x, y, w, color=WHITE, muted=MUTED, gold=GOLD, scale=1.0, label='NEXT PRAYER', countdown='{{next.countdown}}'):
        """One "Next prayer" widget: name, times and Adhan-in / Iqamah-in countdowns."""
        s = scale
        light = color != WHITE
        self.add('next_prayer', 'Next prayer', x, y, w, 370 * s, {
            'label': label, 'text_color': color, 'muted_color': muted, 'accent_color': gold,
            'countdown_bg': 'rgba(13,59,58,0.07)' if light else 'rgba(255,255,255,0.08)',
            'font_size': round(100 * s), 'countdown_size': round(64 * s), 'label_size': round(32 * s), 'times_size': round(36 * s),
            'show_azan_countdown': True, 'show_iqamah_countdown': True,
            'countdown_format': 'in' if countdown == '{{next.in}}' else None,
        })

    def to_json(self):
        doc = {'version': 2, 'canvas': {'width': self.w, 'height': self.h}, 'background': self.bg,
               'settings': self.settings, 'elements': self.elements}
        return {'key': self.key, 'name': self.name, 'category': self.category, 'orientation': self.orientation,
                'width': self.w, 'height': self.h, 'description': self.description, 'tags': self.tags,
                'sort': self.sort, 'document': doc}


def teal_bg(t, pattern='pattern-stars.svg', opacity=0.05):
    t.background(type='gradient', color=TEAL, gradient={'angle': 160, 'from': '#016a67', 'to': '#012f2e'},
                 pattern=ART + pattern if pattern else '', pattern_opacity=opacity)


TICKER_TEXT = ('Please switch off your mobile phone in the prayer hall\n'
               'Straighten the rows and fill the gaps\n'
               'Support your masjid — donate today')

# =========================================================== 1. MOSQUE
t = T('classic-prayer-board', 'Classic Prayer Board', 'mosque', description='Clock, next prayer countdown, announcements and the full day of prayer times.', tags=['prayer', 'countdown', 'announcements', 'teal'], sort=1)
teal_bg(t)
t.header()
t.next_prayer(60, 255, 840)
t.rect('Announcements card', 960, 245, 900, 400, CARD, 28)
t.feed('Announcements', 1000, 275, 820, 340, 'announcements', 'Announcements', empty_text='No announcements right now.')
t.rect('Prayer bar', 60, 690, 1800, 270, CARD, 28)
t.cards(110, 715, 1700, 220)
t.rect('Ticker bar', 0, 990, 1920, 90, 'rgba(0,0,0,0.25)')
t.ticker(0, 990, 1920, 90, TICKER_TEXT)

t = T('classic-prayer-board-portrait', 'Classic Prayer Board', 'mosque', 'portrait', description='Portrait board with clock, countdown, timetable and Jumu\'ah times.', tags=['prayer', 'portrait', 'teal'], sort=2)
teal_bg(t)
t.text('Mosque name', 60, 70, 960, 90, '{{mosque.name}}', size=66, weight=700, align='center', shrink=True)
t.text('Address', 60, 160, 960, 40, '{{mosque.address}}', size=28, color=MUTED, align='center')
t.text('Time', 60, 230, 960, 120, '{{time}}', size=104, weight=700, align='center')
t.text('Date', 60, 350, 960, 44, '{{date}}', size=30, color='rgba(255,255,255,0.85)', align='center')
t.text('Hijri date', 60, 394, 960, 44, '{{hijri}}', size=30, weight=600, color=GOLD, align='center')
t.next_prayer(60, 480, 960, scale=0.95)
t.rect('Timetable card', 60, 880, 960, 660, CARD, 28)
t.table(90, 905, 900, 610, font_size=40)
t.rect('Jummah card', 60, 1570, 960, 230, CARD, 28)
t.text('Jummah title', 100, 1590, 880, 50, "Jumu'ah", size=34, weight=700, color=GOLD)
t.jummah(100, 1645, 880, 135, font_size=34, gap=10, card_bg='rgba(255,255,255,0.05)', show_imam=False)
t.rect('Ticker bar', 0, 1830, 1080, 90, 'rgba(0,0,0,0.25)')
t.ticker(0, 1830, 1080, 90, TICKER_TEXT, font_size=30)

t = T('masjid-skyline', 'Masjid Skyline', 'mosque', description='Elegant welcome board with a mosque skyline, clock and prayer times.', tags=['skyline', 'elegant', 'prayer'], sort=3)
t.background(type='gradient', color=TEAL, gradient={'angle': 180, 'from': '#01403f', 'to': '#027a75'}, pattern=ART + 'pattern-lattice.svg', pattern_opacity=0.04)
t.icon('Skyline', 360, 300, 1200, 340, 'skyline', color='rgba(255,255,255,0.10)', stretch=False)
t.text('Mosque name', 160, 90, 1600, 120, '{{mosque.name}}', size=92, weight=700, align='center', font='Playfair Display', shrink=True)
t.icon('Divider', 760, 215, 400, 40, 'divider', color=GOLD)
t.text('Date line', 160, 265, 1600, 50, '{{date}}  ·  {{hijri}}', size=32, color='rgba(255,255,255,0.85)', align='center')
t.text('Time', 560, 360, 800, 190, '{{time}}', size=170, weight=700, align='center')
t.text('Next prayer line', 360, 560, 1200, 60, 'Next: {{next.name}} at {{next.time}} · {{next.in}}', size=38, weight=500, color=GOLD, align='center')
t.cards(80, 720, 1760, 280, card_bg='rgba(0,0,0,0.22)', font_size=50, card_radius=22)

# ================================================== 2. PRAYER TIMES
t = T('madinah-light', 'Madinah Light', 'prayer_times', description='Bright, high-contrast board: next prayer, announcements and a clear timetable.', tags=['light', 'cream', 'timetable'], sort=10)
t.background(type='color', color='#F4F1EA')
t.rect('Header bar', 0, 0, 1920, 184, '#024746')
t.text('Mosque name', 58, 34, 1100, 80, '{{mosque.name}}', size=60, weight=700, shrink=True)
t.text('Address', 58, 110, 1100, 42, '{{mosque.address}}', size=26, color='#9EE6DA')
t.text('Time', 1300, 22, 560, 86, '{{time}}', size=64, weight=700, align='right')
t.text('Date', 1300, 104, 560, 34, '{{date}}', size=22, color='rgba(255,255,255,0.85)', align='right')
t.text('Hijri date', 1300, 138, 560, 34, '{{hijri}}', size=22, weight=600, color='#9EE6DA', align='right')
t.rect('Next prayer card', 58, 228, 690, 452, WHITE, 28, shadow='soft')
t.next_prayer(78, 262, 650, color='#0D3B3A', muted='#2E6B68', gold=GOLD_DEEP, scale=0.92)
t.rect('Announcements card', 58, 714, 690, 322, WHITE, 28, shadow='soft')
t.feed('Announcements', 92, 744, 620, 270, 'announcements', 'Announcements', title_color='#0D3B3A', accent_color=GOLD_DEEP,
       text_color='#4A5F5E', muted_color='#7C8F8E', title_size=32, item_title_size=30, body_size=24, empty_text='No announcements right now.')
t.rect('Timetable card', 806, 228, 1056, 808, WHITE, 28, shadow='soft')
t.table(866, 262, 936, 740, font_size=40, row_bg='#EEF2F2', text_color='#0D3B3A', muted_color='#4D6F6D',
        iqamah_color='#0E8C82', highlight_bg='#E9B949', highlight_color='#0D3B3A', header_color='#2E6B68')

t = T('iqamah-countdown', 'Iqamah Countdown', 'prayer_times', description='Large countdown to the next iqamah with a slim prayer bar.', tags=['countdown', 'iqamah', 'minimal'], sort=11)
teal_bg(t, 'pattern-diamonds.svg', 0.05)
t.text('Mosque name', 160, 60, 1600, 80, '{{mosque.name}}', size=52, weight=700, align='center')
t.text('Label', 160, 230, 1600, 60, 'IQAMAH IN', size=42, color=MUTED, align='center', letter_spacing=8)
t.text('Prayer', 160, 290, 1600, 160, '{{iqamah.name}}', size=130, weight=700, color=GOLD, align='center')
t.text('Iqamah time', 160, 450, 1600, 70, 'Iqamah · {{iqamah.time}}', size=46, weight=500, align='center')
t.text('Countdown', 160, 530, 1600, 190, '{{iqamah.countdown}}', size=170, weight=700, align='center')
t.rect('Prayer bar', 100, 790, 1720, 230, CARD, 28)
t.cards(140, 810, 1640, 190, font_size=40)

t = T('prayer-timetable-portrait', 'Prayer Timetable', 'prayer_times', 'portrait', description='Tall, easy-to-read timetable with adhan and iqamah columns.', tags=['timetable', 'portrait', 'light'], sort=12)
t.background(type='color', color='#F4F1EA')
t.rect('Header', 0, 0, 1080, 420, '#024746')
t.icon('Pattern star', 860, -60, 300, 300, 'star8', color='rgba(255,255,255,0.06)')
t.text('Mosque name', 60, 60, 960, 90, '{{mosque.name}}', size=62, weight=700, align='center', shrink=True)
t.text('Time', 60, 160, 960, 130, '{{time}}', size=110, weight=700, align='center')
t.text('Date', 60, 290, 960, 44, '{{date}}', size=30, color='rgba(255,255,255,0.85)', align='center')
t.text('Hijri date', 60, 334, 960, 44, '{{hijri}}', size=30, weight=600, color='#9EE6DA', align='center')
t.rect('Next prayer card', 60, 470, 960, 300, WHITE, 28, shadow='soft')
t.text('Label', 60, 500, 960, 50, 'NEXT PRAYER', size=30, color='#2E6B68', align='center', letter_spacing=6)
t.text('Next prayer', 60, 548, 960, 110, '{{next.name}}', size=88, weight=700, color=GOLD_DEEP, align='center')
t.text('Countdown', 60, 660, 960, 80, '{{next.detail}}  ·  {{next.in}}', size=38, weight=600, color='#0D3B3A', align='center')
t.rect('Timetable card', 60, 810, 960, 1040, WHITE, 28, shadow='soft')
t.table(100, 850, 880, 960, font_size=44, row_gap=16, row_bg='#EEF2F2', text_color='#0D3B3A', muted_color='#4D6F6D',
        iqamah_color='#0E8C82', highlight_bg='#E9B949', highlight_color='#0D3B3A', header_color='#2E6B68')

t = T('prayer-cards-bold', 'Bold Prayer Times', 'prayer_times', description='Six large prayer cards with the time and date across the top.', tags=['cards', 'bold'], sort=13)
t.background(type='gradient', color='#0F2D2C', gradient={'angle': 135, 'from': '#0b2322', 'to': '#025a57'}, pattern=ART + 'pattern-lattice.svg', pattern_opacity=0.05)
t.text('Mosque name', 80, 60, 1100, 90, '{{mosque.name}}', size=64, weight=800, shrink=True)
t.text('Date line', 80, 150, 1100, 46, '{{date}}  ·  {{hijri}}', size=30, color=MUTED)
t.text('Time', 1240, 50, 600, 140, '{{time}}', size=110, weight=700, align='right')
t.cards(80, 300, 1760, 520, font_size=66, gap=22, card_radius=26, card_bg='rgba(255,255,255,0.08)', iqamah_prefix='Iqamah ')
t.rect('Next bar', 80, 870, 1760, 140, GOLD, 70)
t.text('Next line', 120, 870, 1680, 140, 'Next: {{next.name}} · {{next.detail}} · {{next.in}}', size=46, weight=700, color=INK, align='center')

# ======================================================= 3. JUMMAH
t = T('jumuah-mubarak', "Jumu'ah Mubarak", 'jummah', description="Friday board with khutbah and salah times, events and today's prayers.", tags=['friday', 'jummah', 'events'], sort=20)
t.background(type='gradient', color=TEAL, gradient={'angle': 200, 'from': '#015957', 'to': '#3a2a10'}, pattern=ART + 'pattern-stars.svg', pattern_opacity=0.04)
t.text('Title', 70, 50, 1100, 140, "Jumu'ah Mubarak", size=104, weight=700, font='Cinzel', color='#F0D28A')
t.text('Time', 1300, 40, 560, 90, '{{time}}', size=72, weight=700, align='right')
t.text('Date', 1300, 124, 560, 38, '{{date}}', size=26, color='rgba(255,255,255,0.85)', align='right')
t.text('Hijri date', 1300, 160, 560, 38, '{{hijri}}', size=26, weight=600, color=GOLD, align='right')
t.rect('Friday card', 70, 250, 860, 520, 'rgba(1,89,87,0.75)', 28, shadow='soft')
t.icon('Friday icon', 110, 285, 56, 56, 'account-group', color=GOLD)
t.text('Friday title', 180, 278, 700, 70, 'Friday prayer', size=44, weight=700)
t.jummah(110, 370, 780, 370, font_size=44)
t.rect('Events card', 990, 250, 860, 520, 'rgba(0,0,0,0.22)', 28)
t.feed('Upcoming events', 1030, 280, 780, 460, 'events', 'Upcoming events', icon='calendar-star', empty_text='No upcoming events.')
t.rect('Prayer bar', 70, 810, 1780, 220, 'rgba(0,0,0,0.25)', 28)
t.cards(110, 830, 1700, 180, font_size=40, show_iqamah=False)

t = T('jummah-times-portrait', "Jumu'ah Times", 'jummah', 'portrait', description="Portrait Jumu'ah poster: khutbah and salah slots, khateeb and a reminder.", tags=['friday', 'portrait'], sort=21)
t.background(type='gradient', color=TEAL, gradient={'angle': 180, 'from': '#01403f', 'to': '#017a75'}, pattern=ART + 'pattern-arabesque.svg', pattern_opacity=0.05)
t.icon('Arch', 90, 120, 900, 1260, 'arch', color='rgba(233,185,73,0.28)')
t.text('Arabic', 140, 300, 800, 120, 'جمعة مباركة', size=96, font='Amiri', weight=700, color='#F0D28A', align='center')
t.text('Title', 190, 430, 700, 110, "Jumu'ah Mubarak", size=66, font='Cinzel', weight=700, align='center', shrink=True)
t.text('Mosque name', 140, 540, 800, 60, '{{mosque.name}}', size=34, color=MUTED, align='center')
t.jummah(170, 660, 740, 520, font_size=50, gap=22, card_bg='rgba(0,0,0,0.22)')
t.text('Reminder', 120, 1440, 840, 220, 'Come early, recite Surah al-Kahf and send salawat upon the Prophet ﷺ', size=40, align='center', color='rgba(255,255,255,0.9)', line_height=1.4)
t.text('Date', 60, 1730, 960, 60, '{{date}} · {{hijri}}', size=30, color=GOLD, align='center')

# ======================================================= 4. RAMADAN
t = T('ramadan-kareem', 'Ramadan Kareem', 'ramadan', description='Ramadan board: sehri and iftar, next prayer countdown and Ramadan notes.', tags=['ramadan', 'purple', 'sehri', 'iftar'], sort=30)
t.background(type='gradient', color='#3A1D5C', gradient={'angle': 160, 'from': '#4a2470', 'to': '#1f0f36'}, pattern=ART + 'pattern-stars.svg', pattern_opacity=0.05)
t.text('Arabic title', 60, 30, 900, 120, 'رمضان كريم', size=96, font='Amiri', weight=700, color='#F2B64C')
t.text('Title', 60, 150, 900, 70, 'Ramadan Kareem', size=50, weight=600)
t.text('Time', 1300, 40, 560, 90, '{{time}}', size=72, weight=700, align='right')
t.text('Date', 1300, 124, 560, 38, '{{date}}', size=26, color='rgba(255,255,255,0.85)', align='right')
t.text('Hijri date', 1300, 160, 560, 38, '{{hijri}}', size=26, weight=600, color='#F2B64C', align='right')
t.rect('Sehri card', 60, 260, 430, 220, 'rgba(255,255,255,0.08)', 26)
t.text('Sehri label', 60, 285, 430, 50, 'SEHRI ENDS', size=28, color='rgba(255,255,255,0.7)', align='center', letter_spacing=4)
t.text('Sehri', 60, 335, 430, 110, '{{sehri}}', size=78, weight=700, align='center')
t.rect('Iftar card', 520, 260, 430, 220, '#F2B64C', 26)
t.text('Iftar label', 520, 285, 430, 50, 'IFTAR', size=28, color='#3A1D5C', align='center', letter_spacing=4)
t.text('Iftar', 520, 335, 430, 110, '{{iftar}}', size=78, weight=700, color='#2A1145', align='center')
t.rect('Next prayer card', 60, 510, 890, 270, 'rgba(255,255,255,0.08)', 26)
t.text('Next label', 60, 530, 890, 50, 'NEXT PRAYER · {{next.name}}', size=30, color='rgba(255,255,255,0.75)', align='center', letter_spacing=3)
t.text('Countdown', 60, 585, 890, 120, '{{next.countdown}}', size=104, weight=700, align='center')
t.text('Iftar countdown', 60, 705, 890, 50, 'Iftar in {{iftar.countdown}}', size=32, weight=600, color='#F2B64C', align='center')
t.rect('Notes card', 990, 260, 870, 520, 'rgba(255,255,255,0.08)', 26)
t.feed('This Ramadan', 1030, 290, 790, 470, 'custom', 'This Ramadan', icon='moon-waning-crescent', layout='list', accent_color='#F2B64C',
       item_title_size=32, body_size=24, show_meta=False, items=[
           {'title': 'Suhoor ends at Fajr adhan', 'description': 'Stop eating when the Fajr adhan begins.'},
           {'title': 'Iftar at Maghrib', 'description': 'Dates and water in the hall every evening.'},
           {'title': 'Taraweeh after Isha', 'description': "20 rak'ah with one juz each night."}])
t.rect('Prayer bar', 60, 810, 1800, 190, 'rgba(255,255,255,0.08)', 26)
t.cards(90, 825, 1740, 160, font_size=36, card_bg='rgba(255,255,255,0.06)', highlight_bg='#F2B64C', highlight_color='#2A1145')
t.ticker(0, 1015, 1920, 65, 'Give your zakat and sadaqah before Eid\nPlease bring a dish to share for community iftar', font_size=30, bg_color='rgba(0,0,0,0.25)')

t = T('sehri-iftar-tonight', 'Sehri & Iftar Today', 'ramadan', description="Night-sky board with today's sehri and iftar times and a live iftar countdown.", tags=['ramadan', 'iftar', 'night', 'lanterns'], sort=31)
t.background(type='image', color='#04122a', src=ART + 'scene-night.svg', fit='cover', overlay='rgba(2,8,20,0.25)')
t.image('Lanterns', 1260, 0, 600, 420, ART + 'lanterns.svg', fit='contain')
t.text('Title', 100, 90, 1100, 110, 'Ramadan Mubarak', size=88, weight=700, font='Playfair Display', color='#F6E7B8')
t.text('Subtitle', 100, 200, 1100, 60, '{{mosque.name}} · {{hijri}}', size=34, color='rgba(255,255,255,0.8)')
t.rect('Sehri card', 100, 340, 520, 300, 'rgba(255,255,255,0.10)', 30, border_width=2, border_color='rgba(246,231,184,0.35)')
t.icon('Sehri icon', 320, 365, 80, 80, 'weather-sunset-up', color='#F6E7B8')
t.text('Sehri label', 100, 450, 520, 50, 'SEHRI ENDS', size=30, color='rgba(255,255,255,0.75)', align='center', letter_spacing=4)
t.text('Sehri', 100, 500, 520, 110, '{{sehri}}', size=84, weight=700, align='center')
t.rect('Iftar card', 660, 340, 520, 300, 'rgba(246,231,184,0.92)', 30)
t.icon('Iftar icon', 880, 365, 80, 80, 'weather-sunset-down', color='#3b2a06')
t.text('Iftar label', 660, 450, 520, 50, 'IFTAR', size=30, color='#3b2a06', align='center', letter_spacing=4)
t.text('Iftar', 660, 500, 520, 110, '{{iftar}}', size=84, weight=700, color='#2a1d04', align='center')
t.rect('Countdown card', 100, 680, 1080, 250, 'rgba(4,18,42,0.6)', 30)
t.text('Iftar countdown label', 100, 700, 1080, 50, 'TIME TO IFTAR', size=30, color='rgba(255,255,255,0.75)', align='center', letter_spacing=6)
t.text('Iftar countdown', 100, 750, 1080, 150, '{{iftar.countdown}}', size=128, weight=700, align='center', color='#F6E7B8')

# ============================================== 5. RAMADAN COUNTDOWN
t = T('ramadan-countdown', 'Ramadan Countdown', 'ramadan_countdown', description='Counts down the days to Ramadan, worked out from the Islamic calendar.', tags=['ramadan', 'countdown', 'crescent'], sort=40)
t.background(type='gradient', color='#0B1F3A', gradient={'angle': 170, 'from': '#132f55', 'to': '#050d1c'}, pattern=ART + 'pattern-stars.svg', pattern_opacity=0.05)
t.icon('Crescent', 1280, 120, 520, 520, 'crescent-star', color='#F6E7B8', opacity=0.9)
t.text('Kicker', 120, 150, 1100, 60, 'COUNTING DOWN TO', size=40, color='rgba(255,255,255,0.7)', letter_spacing=8)
t.text('Title', 120, 210, 1100, 140, 'Ramadan {{ramadan.year}}', size=120, weight=700, font='Playfair Display', color='#F6E7B8')
t.text('Days', 120, 360, 1100, 300, '{{ramadan.days_left}}', size=280, weight=800, color=WHITE, line_height=1)
t.text('Days label', 120, 660, 1100, 90, 'days to go', size=64, weight=600, color='rgba(255,255,255,0.85)')
t.text('Start', 120, 770, 1200, 60, 'Expected to begin {{ramadan.start}}, in shaa Allah', size=38, color='rgba(255,255,255,0.8)')
t.icon('Divider', 120, 860, 360, 36, 'divider', color='#F6E7B8')
t.text('Mosque name', 120, 910, 1200, 60, '{{mosque.name}}', size=36, weight=600, color='#F6E7B8')

t = T('ramadan-countdown-portrait', 'Ramadan Countdown', 'ramadan_countdown', 'portrait', description='Portrait countdown to Ramadan with lanterns and the start date.', tags=['ramadan', 'countdown', 'portrait'], sort=41)
t.background(type='gradient', color='#3A1D5C', gradient={'angle': 180, 'from': '#4a2470', 'to': '#170a29'}, pattern=ART + 'pattern-diamonds.svg', pattern_opacity=0.05)
t.image('Lanterns', 240, 0, 600, 420, ART + 'lanterns.svg', fit='contain')
t.text('Arabic', 60, 480, 960, 140, 'رمضان', size=130, font='Amiri', weight=700, color='#F2B64C', align='center')
t.text('Kicker', 60, 640, 960, 60, 'RAMADAN BEGINS IN', size=38, color='rgba(255,255,255,0.75)', align='center', letter_spacing=6)
t.text('Days', 60, 720, 960, 360, '{{ramadan.days_left}}', size=320, weight=800, align='center', line_height=1)
t.text('Days label', 60, 1080, 960, 90, 'days', size=72, weight=600, color='#F2B64C', align='center')
t.text('Start', 100, 1220, 880, 120, '{{ramadan.start}}', size=44, color='rgba(255,255,255,0.85)', align='center')
t.icon('Divider', 340, 1400, 400, 40, 'divider', color='#F2B64C')
t.text('Hadith', 120, 1460, 840, 180, '“When Ramadan begins, the gates of Paradise are opened.”\n— Sahih al-Bukhari', size=38, italic=True, align='center', color='rgba(255,255,255,0.85)', line_height=1.45)
t.text('Mosque name', 60, 1730, 960, 60, '{{mosque.name}}', size=36, weight=600, align='center')

# ============================================ 6. ISLAMIC ANNOUNCEMENTS
t = T('eid-mubarak', 'Eid Mubarak', 'islamic_announcements', description='Celebratory Eid board with Eid salah times you can edit.', tags=['eid', 'celebration', 'gold'], sort=50)
t.background(type='gradient', color=TEAL, gradient={'type': 'radial', 'x': 50, 'y': 30, 'from': '#028a85', 'to': '#013433'}, pattern=ART + 'pattern-stars.svg', pattern_opacity=0.05)
t.text('Arabic title', 160, 120, 1600, 170, 'عيد مبارك', size=150, font='Amiri', weight=700, color='#F0C35A', align='center')
t.text('Title', 160, 300, 1600, 130, 'Eid Mubarak', size=110, weight=800, align='center')
t.text('Dua', 160, 440, 1600, 60, 'Taqabbal Allahu minna wa minkum — may Allah accept from us and from you', size=36, color='rgba(255,255,255,0.85)', align='center')
t.rect('Salah card', 560, 540, 800, 320, 'rgba(255,255,255,0.08)', 26, border_width=2, border_color='rgba(240,195,90,0.4)')
t.text('Salah title', 560, 570, 800, 70, 'Eid Salah', size=50, weight=700, color='#F0C35A', align='center')
t.text('Salah times', 560, 655, 800, 170, "1st Jama'ah  8:00 AM\n2nd Jama'ah  9:30 AM", size=48, weight=500, align='center', line_height=1.5)
t.text('Mosque name', 70, 920, 1000, 60, '{{mosque.name}}', size=40, weight=700)
t.text('Address', 70, 980, 1000, 40, '{{mosque.address}}', size=26, color=MUTED)
t.text('Time', 1300, 900, 560, 90, '{{time}}', size=64, weight=700, align='right')
t.text('Date', 1300, 985, 560, 40, '{{date}} · {{hijri}}', size=24, color=GOLD, align='right')

t = T('announcement-and-timetable', 'Announcement & Timetable', 'islamic_announcements', description="Your mosque's latest announcement next to today's timetable.", tags=['announcements', 'timetable'], sort=51)
teal_bg(t, 'pattern-diamonds.svg', 0.04)
t.header()
t.rect('Announcement card', 60, 230, 1150, 800, CARD, 28)
t.feed('Announcements', 110, 270, 1050, 720, 'announcements', 'Announcements', item_title_size=58, body_size=38, title_size=44, show_image=False,
       empty_text='No announcements right now.')
t.rect('Timetable card', 1250, 230, 610, 800, CARD, 28)
t.table(1280, 260, 550, 740, font_size=32, row_gap=12, time_col_width=30)

t = T('switch-off-phones', 'Please Switch Off Phones', 'islamic_announcements', description='Polite reminder in English and Arabic with the next prayer and timetable.', tags=['reminder', 'phones', 'etiquette'], sort=52)
teal_bg(t, None)
t.icon('Phone off', 90, 90, 300, 300, 'cellphone-off', color='#C62828', bg_shape='circle', bg_color='#F5A623', padding=24)
t.text('Title', 470, 90, 1380, 200, 'Please switch off\nyour mobile phone', size=82, weight=800, line_height=1.1)
t.text('Arabic', 470, 290, 1380, 80, 'يرجى إغلاق الهاتف المحمول', size=56, font='Amiri', color='#5FD4C4')
t.text('Subtitle', 470, 380, 1380, 60, 'Keep the prayer hall peaceful for everyone.', size=36, color='rgba(255,255,255,0.85)')
t.rect('Next prayer card', 90, 520, 860, 470, CARD, 28)
t.next_prayer(110, 560, 820, countdown='{{next.in}}')
t.rect('Timetable card', 990, 520, 840, 470, CARD, 28)
t.table(1020, 545, 780, 420, font_size=30, row_gap=8, show_sunrise=False)

t = T('support-your-masjid', 'Support Your Masjid', 'islamic_announcements', description='Donation appeal with a QR code linked to your donation page.', tags=['donation', 'qr', 'sadaqah'], sort=53)
teal_bg(t, 'pattern-lattice.svg', 0.04)
t.text('Mosque name', 70, 60, 1100, 70, '{{mosque.name}}', size=48, weight=700)
t.text('Address', 70, 130, 1100, 40, '{{mosque.address}}', size=26, color=MUTED)
t.text('Title', 70, 250, 1100, 130, 'Support your masjid', size=92, weight=800)
t.text('Body', 70, 390, 1080, 220, 'Your donation keeps the lights on, funds weekend Quran classes and helps families in need. Every gift counts — sadaqah jariyah.', size=38, color='rgba(255,255,255,0.88)', line_height=1.45, valign='top')
t.text('Verse', 70, 630, 1100, 60, '“Who is it that would loan Allah a goodly loan…” — Qur\'an 2:245', size=32, color=GOLD, italic=True)
t.rect('QR card', 1290, 230, 560, 520, WHITE, 32, shadow='medium')
t.qr('Donation QR code', 1380, 265, 380, 380, 'https://thehashir.com/donate')
t.text('QR label', 1290, 660, 560, 70, 'Scan to donate', size=42, weight=700, color=INK, align='center')
t.rect('Prayer bar', 70, 790, 1780, 220, CARD, 28)
t.cards(110, 810, 1700, 180, font_size=40)

t = T('salat-al-janazah', 'Salat al-Janazah', 'islamic_announcements', description='Respectful funeral prayer notice with editable details.', tags=['janazah', 'funeral', 'notice'], sort=54)
t.background(type='gradient', color='#2B2F33', gradient={'angle': 180, 'from': '#33383d', 'to': '#1b1e21'})
t.text('Verse', 160, 60, 1600, 110, 'إِنَّا لِلَّٰهِ وَإِنَّا إِلَيْهِ رَاجِعُونَ', size=80, font='Amiri', color='#D9D4C7', align='center')
t.text('Transliteration', 160, 170, 1600, 50, "Inna lillahi wa inna ilayhi raji'un", size=32, color='rgba(255,255,255,0.65)', align='center')
t.text('Title', 160, 240, 1600, 120, 'Salat al-Janazah', size=92, weight=700, align='center')
t.rect('Details card', 360, 390, 1200, 330, 'rgba(255,255,255,0.06)', 26, border_width=2, border_color='rgba(255,255,255,0.12)')
t.text('Details', 400, 405, 1120, 300, 'for the late [Name]\nafter Dhuhr salah today, in the main prayer hall\nBurial to follow — please make du\'a for the deceased', size=36, align='center', line_height=1.5, color='rgba(255,255,255,0.9)')
t.rect('Prayer bar', 100, 780, 1720, 240, 'rgba(255,255,255,0.05)', 28)
t.cards(140, 800, 1640, 200, font_size=40, highlight_bg='#D9D4C7', highlight_color='#1b1e21', show_sunrise=False)

t = T('verse-of-the-day', 'Verse of the Day', 'islamic_announcements', description='A Quran verse or hadith in large type with the prayer bar.', tags=['quran', 'quote', 'hadith'], sort=55)
teal_bg(t, 'pattern-stars.svg', 0.04)
t.header()
t.icon('Quote mark', 900, 290, 120, 100, 'format-quote-open', color=GOLD)
t.text('Verse', 160, 390, 1600, 220, '“Indeed, prayer prohibits immorality and wrongdoing.”', size=72, italic=True, align='center', font='Playfair Display', line_height=1.25)
t.text('Reference', 160, 620, 1600, 60, "— Qur'an 29:45", size=38, align='center', color='rgba(255,255,255,0.85)')
t.rect('Prayer bar', 60, 760, 1800, 250, CARD, 28)
t.cards(100, 780, 1720, 210, font_size=46)

# ================================================ 7. ISLAMIC EVENTS
t = T('upcoming-events', 'Upcoming Events', 'islamic_events', description='Your upcoming events one after another, with photos when available.', tags=['events', 'calendar'], sort=60)
teal_bg(t, 'pattern-lattice.svg', 0.04)
t.icon('Calendar icon', 70, 60, 90, 90, 'calendar-star', color=GOLD)
t.text('Title', 180, 50, 1100, 110, 'Upcoming Events', size=80, weight=800)
t.text('Mosque name', 180, 150, 1100, 50, 'at {{mosque.name}}', size=34, color=MUTED)
t.text('Time', 1300, 60, 560, 80, '{{time}}', size=64, weight=700, align='right')
t.text('Date', 1300, 140, 560, 40, '{{date}}', size=26, color=GOLD, align='right')
t.rect('Event card', 70, 260, 1780, 620, CARD, 32)
t.feed('Events', 120, 300, 1680, 540, 'events', '', icon='', show_header=False, show_image=True, item_title_size=72, body_size=40, image_radius=24,
       empty_text='No upcoming events. Add events to your mosque profile on The Hashir.')
t.ticker(0, 960, 1920, 90, 'Next prayer: {{next.name}} at {{next.time}}\nFollow {{mosque.name}} on The Hashir for every event', bg_color='rgba(0,0,0,0.25)')

t = T('event-poster', 'Special Event Poster', 'islamic_events', description='Poster for a single event: title, date, time and place, all editable.', tags=['poster', 'event', 'arch'], sort=61)
t.background(type='color', color='#160F30')
t.image('Scene', 1000, 0, 920, 1080, ART + 'scene-sunset.svg', fit='cover')
t.rect('Fade', 1000, 0, 360, 1080, '#160F30', 0, gradient={'angle': 90, 'from': '#160F30', 'to': 'rgba(22,15,48,0)'})
t.icon('Arch', 1280, 170, 440, 620, 'arch', color='rgba(255,255,255,0.85)')
t.text('Kicker', 90, 150, 900, 50, 'COMMUNITY EVENT', size=32, weight=700, color='#F2B64C', letter_spacing=6)
t.text('Title', 90, 210, 960, 260, 'Family Seerah Night', size=110, weight=800, font='Playfair Display', line_height=1.05, valign='top')
t.text('Description', 90, 490, 900, 140, 'Stories from the life of the Prophet ﷺ for the whole family, with dinner.', size=36, color='rgba(255,255,255,0.85)', line_height=1.4, valign='top')
t.icon('Date icon', 90, 670, 56, 56, 'calendar', color='#F2B64C')
t.text('Date', 165, 665, 800, 66, 'Saturday, 20 December', size=40, weight=600)
t.icon('Time icon', 90, 755, 56, 56, 'clock-outline', color='#F2B64C')
t.text('Event time', 165, 750, 800, 66, 'After Maghrib · 5:00 PM', size=40, weight=600)
t.icon('Place icon', 90, 840, 56, 56, 'map-marker', color='#F2B64C')
t.text('Place', 165, 835, 800, 66, '{{mosque.name}}, main hall', size=40, weight=600)

t = T('events-portrait', 'Events Board', 'islamic_events', 'portrait', description='Portrait list of upcoming events with the time and next prayer.', tags=['events', 'portrait', 'list'], sort=62)
teal_bg(t, 'pattern-stars.svg', 0.04)
t.text('Mosque name', 60, 70, 960, 80, '{{mosque.name}}', size=56, weight=700, align='center')
t.text('Time line', 60, 150, 960, 50, '{{time}} · {{date}}', size=32, color=MUTED, align='center')
t.icon('Divider', 340, 230, 400, 40, 'divider', color=GOLD)
t.text('Title', 60, 290, 960, 100, 'Upcoming Events', size=72, weight=800, align='center')
t.rect('Events card', 60, 430, 960, 1220, CARD, 30)
t.feed('Events', 110, 480, 860, 1130, 'events', '', icon='', show_header=False, layout='list', item_title_size=58, body_size=36, gap=70, list_lines=3,
       empty_text='No upcoming events.')
t.rect('Next bar', 60, 1700, 960, 150, GOLD, 30)
t.text('Next line', 80, 1700, 920, 150, '{{next.name}} · {{next.time}}\n{{next.in}}', size=40, weight=700, color=INK, align='center')

# ================================================ 8. PROGRAMS
t = T('weekly-programs', 'Weekly Programs', 'programs', description="All of the mosque's regular programs as a clear list.", tags=['programs', 'classes', 'list'], sort=70)
teal_bg(t, 'pattern-lattice.svg', 0.04)
t.header()
t.text('Title', 60, 220, 1100, 100, 'Weekly Programs', size=72, weight=800)
t.rect('Programs card', 60, 340, 1180, 690, CARD, 30)
t.feed('Programs', 100, 380, 1100, 620, 'programs', '', icon='', show_header=False, layout='list', item_title_size=40, body_size=27, gap=26, list_lines=1,
       empty_text='No programs listed yet. Add programs to your mosque profile on The Hashir.')
t.rect('Services card', 1280, 340, 580, 690, CARD, 30)
t.feed('Services', 1310, 370, 520, 630, 'services', 'Our services', icon='hand-heart', title_size=36, item_title_size=34, body_size=24, layout='list', list_lines=1, gap=26,
       empty_text='No services listed yet.')

t = T('programs-events-portrait', 'Programs & Events', 'programs', 'portrait', description='Portrait board: next prayer, programs and events, and the timetable.', tags=['programs', 'events', 'portrait'], sort=71)
teal_bg(t, 'pattern-stars.svg', 0.04)
t.text('Mosque name', 60, 60, 960, 80, '{{mosque.name}}', size=56, weight=700, align='center')
t.text('Address', 60, 140, 960, 40, '{{mosque.address}}', size=26, color=MUTED, align='center')
t.text('Time', 60, 190, 960, 100, '{{time}}', size=80, weight=700, align='center')
t.text('Date', 60, 290, 960, 40, '{{date}} · {{hijri}}', size=26, color=GOLD, align='center')
t.rect('Next card', 60, 360, 960, 260, CARD, 28)
t.text('Label', 60, 380, 960, 44, 'NEXT PRAYER', size=28, color=MUTED, align='center', letter_spacing=6)
t.text('Next prayer', 60, 420, 960, 110, '{{next.name}}', size=88, weight=700, color=GOLD, align='center')
t.text('Next detail', 60, 530, 960, 60, '{{next.detail}} · {{next.in}}', size=34, weight=600, align='center')
t.rect('Feed card', 60, 650, 960, 520, CARD, 28)
t.feed('Programs & events', 100, 690, 880, 450, 'programs', 'Programs & events', icon='calendar', layout='list', list_lines=1, gap=26, item_title_size=38, body_size=26, empty_text='No programs right now.')
t.rect('Timetable card', 60, 1200, 960, 660, CARD, 28)
t.table(90, 1225, 900, 610, font_size=38)

# ======================================= 9. GENERAL ANNOUNCEMENTS
t = T('big-announcement', 'Big Announcement', 'announcements', description='One clear message with a picture. Works for any organisation.', tags=['announcement', 'general', 'image'], sort=80)
t.background(type='color', color='#F7F8F8')
t.image('Picture', 1020, 0, 900, 1080, ART + 'scene-teal.svg', fit='cover')
t.rect('Accent bar', 100, 160, 120, 14, TEAL, 7)
t.text('Kicker', 100, 200, 860, 60, 'ANNOUNCEMENT', size=34, weight=700, color=TEAL, letter_spacing=6)
t.text('Title', 100, 270, 880, 330, 'Write your headline here', size=104, weight=800, color='#101828', line_height=1.05, valign='top')
t.text('Body', 100, 540, 860, 220, 'Add a few lines with the details people need: what is happening, when, and where.', size=40, color='#475467', line_height=1.45, valign='top')
t.rect('Button', 100, 800, 420, 100, TEAL, 50)
t.text('Button text', 100, 800, 420, 100, 'Learn more', size=38, weight=700, align='center')

t = T('notice-board-portrait', 'Notice Board', 'announcements', 'portrait', description='Portrait notice with a title, three key points and a footer.', tags=['notice', 'portrait', 'general'], sort=81)
t.background(type='color', color='#F7F8F8')
t.rect('Top band', 0, 0, 1080, 520, TEAL, 0, gradient={'angle': 160, 'from': '#027a75', 'to': '#013433'})
t.icon('Icon', 440, 90, 200, 200, 'bullhorn', color=WHITE, bg_shape='circle', bg_color='rgba(255,255,255,0.12)', padding=26)
t.text('Title', 60, 320, 960, 150, 'Important Notice', size=96, weight=800, align='center')
points = [('check-circle', 'First point people should know'), ('check-circle', 'Second point, short and clear'), ('check-circle', 'Third point with a time or place'), ('information', 'Ask at the office for more details')]
for i, (ic, tx) in enumerate(points):
    y = 600 + i * 270
    t.rect('Point card %d' % (i + 1), 60, y, 960, 210, WHITE, 26, shadow='soft')
    t.icon('Point icon %d' % (i + 1), 100, y + 65, 80, 80, ic, color=TEAL)
    t.text('Point %d' % (i + 1), 210, y + 20, 780, 170, tx, size=44, weight=600, color='#101828')
t.text('Footer', 60, 1720, 960, 80, '{{mosque.name}}', size=40, weight=700, color=TEAL, align='center')
t.text('Footer date', 60, 1795, 960, 60, '{{date}}', size=30, color='#667085', align='center')

t = T('three-announcements', 'Three Announcements', 'announcements', description='Three cards side by side for short notices.', tags=['cards', 'general'], sort=82)
t.background(type='gradient', color='#101828', gradient={'angle': 160, 'from': '#1d2939', 'to': '#0b111c'})
t.text('Title', 100, 70, 1400, 110, 'This week', size=86, weight=800)
t.text('Date', 1300, 90, 520, 60, '{{date.short}}', size=36, color='#98A2B3', align='right')
for i, (ic, ti, bd, col) in enumerate([('calendar', 'Meeting', 'Monthly members meeting on Sunday at 2 PM.', '#36BFFA'),
                                       ('school', 'Classes', 'New term starts next week. Register at the office.', '#FDB022'),
                                       ('hand-heart', 'Volunteers', 'Help us set up for the community dinner.', '#32D583')]):
    x = 100 + i * 590
    t.rect('Card %d' % (i + 1), x, 250, 540, 700, 'rgba(255,255,255,0.06)', 30, border_width=2, border_color='rgba(255,255,255,0.08)')
    t.icon('Icon %d' % (i + 1), x + 50, 300, 120, 120, ic, color=col, bg_shape='rounded', bg_color='rgba(255,255,255,0.06)', radius=30, padding=17)
    t.text('Card title %d' % (i + 1), x + 50, 460, 440, 90, ti, size=56, weight=700)
    t.text('Card text %d' % (i + 1), x + 50, 560, 440, 330, bd, size=36, color='#D0D5DD', line_height=1.45, valign='top')

# ================================================ 10. WELCOME
t = T('welcome-masjid', 'Welcome to the Masjid', 'welcome', description="Greeting over your mosque's cover photo (or the built-in illustration).", tags=['welcome', 'greeting', 'photo'], sort=90)
t.background(type='image', color=TEAL_DARK, src=ART + 'scene-sunset.svg', fit='cover', overlay='rgba(1,40,39,0.45)')
t.text('Arabic greeting', 160, 230, 1600, 140, 'السلام عليكم', size=120, font='Amiri', weight=700, color='#F6E7B8', align='center')
t.text('Greeting', 160, 380, 1600, 80, 'As-salamu alaykum', size=56, weight=500, align='center', color='rgba(255,255,255,0.9)')
t.text('Welcome', 160, 470, 1600, 150, 'Welcome to {{mosque.name}}', size=96, weight=800, align='center', shrink=True, effect='lift')
t.icon('Divider', 760, 640, 400, 40, 'divider', color='#F6E7B8')
t.text('Line', 160, 700, 1600, 60, 'Next prayer: {{next.name}} at {{next.time}}', size=40, weight=600, align='center', color='#F6E7B8', effect='shadow')
t.text('Time', 1360, 960, 500, 80, '{{time}}', size=56, weight=700, align='right')

t = T('welcome-portrait', 'Welcome', 'welcome', 'portrait', description='Portrait welcome sign for the entrance.', tags=['welcome', 'portrait', 'entrance'], sort=91)
t.background(type='gradient', color=TEAL, gradient={'angle': 180, 'from': '#027a75', 'to': '#012f2e'}, pattern=ART + 'pattern-arabesque.svg', pattern_opacity=0.05)
t.icon('Arch', 90, 220, 900, 1300, 'arch', color='rgba(246,231,184,0.22)')
t.icon('Crescent', 430, 330, 220, 220, 'crescent-star', color='#F6E7B8')
t.text('Arabic greeting', 120, 620, 840, 140, 'أهلاً وسهلاً', size=110, font='Amiri', weight=700, color='#F6E7B8', align='center')
t.text('Welcome', 120, 790, 840, 120, 'Welcome', size=110, weight=800, align='center')
t.text('Mosque name', 160, 930, 760, 200, '{{mosque.name}}', size=60, weight=600, align='center', line_height=1.2)
t.text('Etiquette', 160, 1180, 760, 220, 'Please remove your shoes and keep your phone on silent', size=38, align='center', color='rgba(255,255,255,0.85)', line_height=1.4)
t.icon('Skyline', 0, 1620, 1080, 300, 'skyline', color='rgba(0,0,0,0.25)', stretch=True)

# ============================================= 11. INFORMATION
t = T('mosque-information', 'Mosque Information', 'information', description="Contact details, services and a QR code to your mosque's page.", tags=['contact', 'services', 'qr'], sort=100)
teal_bg(t, 'pattern-lattice.svg', 0.04)
t.image('Logo', 70, 60, 150, 150, '', bind='mosque.logo', fit='contain', radius=20, bg_color=WHITE)
t.text('Mosque name', 250, 60, 1000, 90, '{{mosque.name}}', size=64, weight=800, shrink=True)
t.text('Also known as', 250, 150, 1000, 50, '{{mosque.aka}}', size=32, color=MUTED)
t.rect('Contact card', 70, 270, 900, 560, CARD, 30)
rows = [('map-marker', '{{mosque.full_address}}'), ('phone', '{{mosque.phone}}'), ('email', '{{mosque.email}}'), ('web', '{{mosque.website}}')]
for i, (ic, tx) in enumerate(rows):
    y = 310 + i * 125
    t.icon('Contact icon %d' % (i + 1), 110, y + 15, 64, 64, ic, color=GOLD)
    t.text('Contact %d' % (i + 1), 200, y, 740, 100, tx, size=34, weight=500, shrink=True)
t.rect('Services card', 1010, 270, 840, 560, CARD, 30)
t.feed('Services', 1050, 300, 760, 500, 'services', 'Our services', icon='hand-heart', layout='list', item_title_size=36, body_size=24, list_lines=1,
       empty_text='No services listed yet.')
t.rect('QR card', 70, 870, 900, 160, WHITE, 26)
t.qr('Website QR code', 90, 880, 140, 140, 'https://thehashir.com', color=INK)
t.text('QR text', 260, 880, 680, 140, 'Scan for prayer times, events and programs on The Hashir', size=32, weight=600, color=INK)
t.rect('Next bar', 1010, 870, 840, 160, GOLD, 26)
t.text('Next line', 1030, 870, 800, 160, 'Next: {{next.name}} {{next.time}}\n{{next.in}}', size=38, weight=700, color=INK, align='center')

t = T('opening-hours', 'Opening Hours & Info', 'information', description='Simple information board with opening hours and facilities.', tags=['hours', 'facilities', 'light'], sort=101)
t.background(type='color', color='#F4F1EA')
t.rect('Side band', 0, 0, 640, 1080, TEAL, 0, gradient={'angle': 180, 'from': '#027a75', 'to': '#013433'})
t.icon('Mosque icon', 200, 150, 240, 240, 'mosque', color='#F6E7B8')
t.text('Mosque name', 60, 430, 520, 200, '{{mosque.name}}', size=58, weight=800, align='center', line_height=1.15)
t.text('Address', 60, 650, 520, 150, '{{mosque.address}}', size=30, align='center', color='rgba(255,255,255,0.8)', line_height=1.4)
t.text('Time', 60, 900, 520, 100, '{{time}}', size=72, weight=700, align='center')
t.text('Title', 720, 100, 1100, 100, 'Opening hours', size=72, weight=800, color=INK)
t.text('Hours', 720, 230, 1100, 330, 'Daily: 30 minutes before Fajr until after Isha\nOffice: Monday – Friday, 10 AM – 4 PM\nLibrary: weekends after Dhuhr', size=40, color='#344054', line_height=1.7, valign='top')
t.text('Facilities title', 720, 600, 1100, 80, 'Facilities', size=52, weight=800, color=INK)
for i, (ic, tx) in enumerate([('wheelchair-accessibility', 'Step-free access'), ('parking', 'Parking at the rear'), ('water', "Wudu' area"), ('human-male-female-child', "Sisters' prayer hall")]):
    x = 720 + (i % 2) * 560
    y = 700 + (i // 2) * 130
    t.icon('Facility icon %d' % (i + 1), x, y + 15, 70, 70, ic, color=TEAL)
    t.text('Facility %d' % (i + 1), x + 90, y, 460, 100, tx, size=36, weight=600, color='#344054')

# ================================================== 12. NEWS
t = T('news-and-updates', 'News & Updates', 'news', description='Headline-style board for the latest announcements, with images.', tags=['news', 'headlines', 'ticker'], sort=110)
t.background(type='color', color='#0F1B1B')
t.rect('Top bar', 0, 0, 1920, 130, TEAL)
t.icon('News icon', 60, 30, 70, 70, 'newspaper-variant', color=GOLD)
t.text('Title', 150, 20, 900, 90, 'News & Updates', size=56, weight=800)
t.text('Mosque name', 1000, 20, 860, 90, '{{mosque.name}}', size=34, weight=600, align='right', color='rgba(255,255,255,0.85)')
t.feed('Latest news', 60, 180, 1800, 700, 'announcements', '', icon='', show_header=False, show_image=True, item_title_size=96, body_size=54,
       image_radius=20, interval_seconds=10, empty_text='No news right now.')
t.rect('Live tag', 0, 960, 220, 120, '#C62828')
t.text('Live tag text', 0, 960, 220, 120, 'LATEST', size=36, weight=800, align='center')
t.ticker(220, 960, 1700, 120, '', source='announcements', font_size=40, bg_color='#1B2B2B')

t = T('community-news-portrait', 'Community News', 'news', 'portrait', description='Portrait news column with the date and a scrolling ticker.', tags=['news', 'portrait'], sort=111)
t.background(type='color', color='#F7F8F8')
t.rect('Header', 0, 0, 1080, 300, TEAL)
t.text('Kicker', 60, 60, 960, 50, '{{date}}', size=30, color='#9EE6DA')
t.text('Title', 60, 110, 960, 130, 'Community News', size=92, weight=800)
t.feed('News', 60, 360, 960, 1360, 'announcements', '', icon='', show_header=False, layout='list', item_title_size=62, body_size=38, gap=64, list_lines=4,
       title_color='#101828', item_title_color='#101828', text_color='#475467', accent_color=TEAL, empty_text='No news right now.')
t.ticker(0, 1800, 1080, 120, '{{mosque.name}} · {{mosque.website}}', font_size=36, bg_color=TEAL)

# ======================================== 13. IMAGE AND VIDEO
t = T('full-screen-picture', 'Full-Screen Picture', 'media', description='One picture across the whole screen with a caption bar.', tags=['image', 'photo', 'caption'], sort=120)
t.background(type='color', color='#000000')
t.image('Picture', 0, 0, 1920, 1080, ART + 'scene-sunset.svg', fit='cover')
t.rect('Caption bar', 0, 880, 1920, 200, '#000', 0, gradient={'angle': 180, 'from': 'rgba(0,0,0,0)', 'to': 'rgba(0,0,0,0.75)'})
t.text('Caption', 80, 930, 1300, 110, 'Add a caption for your picture', size=60, weight=700, effect='shadow')
t.text('Mosque name', 1300, 960, 560, 70, '{{mosque.name}}', size=32, weight=600, align='right', color='rgba(255,255,255,0.85)')

t = T('video-with-prayer-bar', 'Video with Prayer Bar', 'media', description='Play a video with the prayer times and clock alongside.', tags=['video', 'prayer', 'logo'], sort=121)
t.background(type='color', color='#0B1414')
t.add('video', 'Video', 40, 40, 1400, 788, {'src': '', 'poster': ART + 'scene-teal.svg', 'fit': 'cover', 'loop': True, 'radius': 24})
t.rect('Side panel', 1480, 40, 400, 788, TEAL, 24)
t.image('Logo', 1580, 80, 200, 200, '', bind='mosque.logo', fit='contain', radius=100, bg_color=WHITE)
t.text('Mosque name', 1500, 300, 360, 120, '{{mosque.name}}', size=34, weight=700, align='center', shrink=True)
t.text('Time', 1500, 440, 360, 100, '{{time}}', size=64, weight=700, align='center')
t.text('Date', 1500, 540, 360, 50, '{{date.short}}', size=26, color=MUTED, align='center')
t.text('Next label', 1500, 620, 360, 40, 'NEXT PRAYER', size=24, color=MUTED, align='center', letter_spacing=4)
t.text('Next prayer', 1500, 660, 360, 70, '{{next.name}}', size=52, weight=700, color=GOLD, align='center')
t.text('Next in', 1500, 730, 360, 50, '{{next.in}}', size=30, weight=600, align='center')
t.cards(40, 860, 1840, 180, font_size=38, card_bg='rgba(255,255,255,0.07)')

t = T('photo-showcase', 'Photo Showcase', 'media', description='Three-picture collage with a title, for events and activities.', tags=['photos', 'collage', 'gallery'], sort=122)
t.background(type='color', color='#F4F1EA')
t.image('Main picture', 60, 60, 1100, 960, ART + 'scene-sunset.svg', radius=30)
t.image('Picture 2', 1200, 60, 660, 460, ART + 'scene-teal.svg', radius=30)
t.image('Picture 3', 1200, 560, 660, 460, ART + 'scene-night.svg', radius=30)
t.rect('Title card', 100, 760, 900, 220, 'rgba(255,255,255,0.92)', 26, shadow='soft')
t.text('Title', 140, 780, 840, 100, 'Our community', size=64, weight=800, color=INK)
t.text('Subtitle', 140, 880, 840, 70, 'Moments from {{mosque.name}}', size=34, color='#475467')

# ============================================= 14. CLOCK AND DATE
t = T('big-clock', 'Big Clock', 'clock', description='A large clock with the Gregorian and Hijri date.', tags=['clock', 'date', 'hijri'], sort=130)
t.background(type='gradient', color='#0B1414', gradient={'angle': 160, 'from': '#103231', 'to': '#050a0a'})
t.text('Time', 100, 230, 1720, 400, '{{time}}', size=300, weight=700, align='center', font='Inter', letter_spacing=-4, shrink=True)
t.text('Date', 100, 650, 1720, 90, '{{date}}', size=64, weight=500, align='center', color='rgba(255,255,255,0.9)')
t.text('Hijri date', 100, 750, 1720, 80, '{{hijri}}', size=54, weight=600, align='center', color=GOLD)
t.text('Mosque name', 100, 940, 1720, 60, '{{mosque.name}}', size=32, align='center', color=MUTED)

t = T('minimal-clock-light', 'Minimal Clock', 'clock', description='Clean, light clock and date for reception areas.', tags=['clock', 'minimal', 'light'], sort=131)
t.background(type='color', color='#F7F8F8')
t.rect('Accent line', 860, 250, 200, 10, TEAL, 5)
t.text('Weekday', 100, 290, 1720, 90, '{{weekday}}', size=64, weight=600, align='center', color=TEAL, uppercase=True, letter_spacing=10)
t.text('Time', 100, 390, 1720, 300, '{{time}}', size=240, weight=300, align='center', color='#101828', font='Montserrat')
t.text('Date', 100, 700, 1720, 80, '{{date.long}} · {{hijri}}', size=50, align='center', color='#475467')

t = T('clock-and-next-prayer-portrait', 'Clock & Next Prayer', 'clock', 'portrait', description='Portrait clock with the next prayer and countdown.', tags=['clock', 'portrait', 'countdown'], sort=132)
t.background(type='gradient', color=TEAL, gradient={'angle': 180, 'from': '#027a75', 'to': '#012f2e'}, pattern=ART + 'pattern-stars.svg', pattern_opacity=0.05)
t.text('Mosque name', 60, 120, 960, 80, '{{mosque.name}}', size=52, weight=700, align='center')
t.text('Time', 60, 330, 960, 260, '{{time|12}}', size=230, weight=700, align='center')
t.text('AM/PM', 60, 590, 960, 80, '{{time.ampm}}', size=64, weight=600, align='center', color=GOLD)
t.text('Date', 60, 700, 960, 60, '{{date}}', size=38, align='center', color='rgba(255,255,255,0.9)')
t.text('Hijri date', 60, 760, 960, 60, '{{hijri}}', size=38, weight=600, align='center', color=GOLD)
t.rect('Next card', 60, 880, 960, 420, CARD, 32)
t.next_prayer(60, 905, 960, scale=1.0)
t.rect('Timetable card', 60, 1340, 960, 520, CARD, 32)
t.table(90, 1360, 900, 480, font_size=34, row_gap=10, show_sunrise=False, show_arabic=False)


def sql_str(s):
    return "'" + s.replace('\\', '\\\\').replace("'", "''").replace('\n', '\\n').replace('\r', '') + "'"


def main():
    out_dir = os.path.join(ROOT, 'tools', 'templates', 'out')
    os.makedirs(out_dir, exist_ok=True)
    data = [t.to_json() for t in TEMPLATES]
    keys = [d['key'] for d in data]
    assert len(keys) == len(set(keys)), 'duplicate template keys'
    with open(os.path.join(out_dir, 'templates.json'), 'w', encoding='utf-8') as f:
        json.dump(data, f, ensure_ascii=False, indent=1)

    lines = [
        '-- =============================================================================',
        '-- The Hashir Digital Signage: built-in template library (%d templates).' % len(data),
        '-- Generated by tools/templates/build_templates.py, do not edit by hand.',
        '-- Run after 2027_01_signage_designer.sql. Safe to re-run: templates are',
        '-- matched on template_key and updated in place; designs the mosques made',
        '-- from them are copies and are not affected.',
        '-- =============================================================================',
        'SET NAMES utf8mb4;',
        '',
    ]
    for d in data:
        doc = json.dumps(d['document'], ensure_ascii=False, separators=(',', ':'))
        dynamic = 1 if ('{{' in doc or '"prayer_' in doc or '"jummah"' in doc or '"bind"' in doc) else 0
        thumb = 'signage/assets/templates/%s.jpg' % d['key']
        lines.append(
            'INSERT INTO `th_display_design_templates` (`template_key`, `venue_id`, `name`, `description`, `category`, `tags`, '
            '`orientation`, `width`, `height`, `document_json`, `thumbnail`, `is_dynamic`, `sort_order`, `status`, `created_by_type`)\n'
            'VALUES (%s, NULL, %s, %s, %s, %s, %s, %d, %d, %s, %s, %d, %d, \'active\', \'system\')\n'
            'ON DUPLICATE KEY UPDATE `name` = VALUES(`name`), `description` = VALUES(`description`), `category` = VALUES(`category`), '
            '`tags` = VALUES(`tags`), `orientation` = VALUES(`orientation`), `width` = VALUES(`width`), `height` = VALUES(`height`), '
            '`document_json` = VALUES(`document_json`), `thumbnail` = VALUES(`thumbnail`), `is_dynamic` = VALUES(`is_dynamic`), '
            '`sort_order` = VALUES(`sort_order`);'
            % (sql_str(d['key']), sql_str(d['name']), sql_str(d['description']), sql_str(d['category']), sql_str(','.join(d['tags'])),
               sql_str(d['orientation']), d['width'], d['height'], sql_str(doc), sql_str(thumb), dynamic, d['sort']))
        lines.append('')
    with open(os.path.join(ROOT, 'database', '2027_01_signage_templates.sql'), 'w', encoding='utf-8') as f:
        f.write('\n'.join(lines))
    cats = {}
    for d in data:
        cats[d['category']] = cats.get(d['category'], 0) + 1
    print('%d templates' % len(data), cats)


if __name__ == '__main__':
    main()
