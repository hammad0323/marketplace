/*
 * Sample mosque data, used only where no real mosque data is available:
 * template thumbnails and the template preview before a user is signed in.
 * Real screens always use the mosque's own records from the database.
 */
(function (root) {
  'use strict';
  function pad(n) { return (n < 10 ? '0' : '') + n; }
  function key(d) { return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()); }
  function days(from) {
    var out = [], base = new Date(from.getFullYear(), from.getMonth(), from.getDate());
    for (var i = -1; i < 14; i++) {
      var d = new Date(base.getTime() + i * 86400000);
      out.push({ date: key(d), available: true, islamic_date: null, prayer_times: {
        fajr: { azan: '05:42', iqama: '06:15' }, sunrise: { azan: '07:18', iqama: null },
        dhuhr: { azan: '12:24', iqama: '13:00' }, asr: { azan: '15:38', iqama: '15:45' },
        maghrib: { azan: '17:06', iqama: '17:11' }, isha: { azan: '18:32', iqama: '18:45' } } });
    }
    return out;
  }
  function plus(n) { var d = new Date(); d.setDate(d.getDate() + n); return key(d); }
  root.DesignSample = function (now) {
    now = now || new Date();
    return {
      profile: {
        venue_id: 0, venue_title: 'Masjid Al-Noor', venue_aka: 'Al-Noor Islamic Centre',
        street_address: '123 Main Street', city: 'Toronto', state: 'Ontario', country: 'Canada', postal_code: 'M1A 2B3',
        phone_number: '+1 (416) 555-0123', email_address: 'info@masjidalnoor.org', website_link: 'www.masjidalnoor.org',
        profile_image_url: '/display/assets/art/sample-logo.svg', cover_image_url: '/display/assets/art/scene-sunset.svg',
        about_details: 'A welcoming masjid serving the community with daily prayers, classes and family programs.'
      },
      prayer_days: days(now),
      jummah: [
        { azan_time: '12:55', iqama_time: '13:15', imam_name: 'Sheikh Abdullah', place: 'Main hall' },
        { azan_time: '14:15', iqama_time: '14:35', imam_name: 'Imam Yusuf', place: 'Main hall' }
      ],
      announcements: [
        { title: 'Weekend Quran Classes', description: 'Registration is now open for children aged 6–14. Speak to the office after any prayer.', date: plus(-1) },
        { title: 'Community Iftar', description: 'Join us every Saturday at Maghrib. Everyone is welcome — please bring a dish to share.', date: plus(-2) },
        { title: 'Parking reminder', description: 'Please do not block our neighbours’ driveways during Jumu’ah.', date: plus(-3) }
      ],
      events: [
        { title: 'Family Seerah Night', description: 'Stories from the life of the Prophet ﷺ for the whole family, followed by dinner.', start_date: plus(2), time: 'After Maghrib', location: 'Main hall', image: '/display/assets/art/scene-sunset.svg' },
        { title: 'Youth Football Tournament', description: 'Teams of five, ages 12–18. Register at the front desk.', start_date: plus(6), time: '10:00 AM', location: 'Community field', image: '/display/assets/art/scene-teal.svg' },
        { title: 'Charity Bake Sale', description: 'All proceeds support the local food bank.', start_date: plus(9), time: 'After Jumu’ah', location: 'Foyer', image: '/display/assets/art/scene-night.svg' }
      ],
      programs: [
        { title: 'Tafsir Circle', description: 'Weekly tafsir of Surah al-Kahf with Sheikh Abdullah.', day: 'Monday', time: 'After Isha' },
        { title: 'Sisters’ Halaqa', description: 'Study circle for sisters, with childcare.', day: 'Wednesday', time: '11:00 AM' },
        { title: 'Arabic for Beginners', description: 'Read and understand the Quran, step by step.', day: 'Saturday', time: '10:00 AM' },
        { title: 'Youth Night', description: 'Games, talks and dinner for ages 13–18.', day: 'Friday', time: 'After Maghrib' }
      ],
      services: [
        { title: 'Nikah services', description: 'Marriage ceremonies and counselling.' },
        { title: 'Funeral services', description: 'Janazah prayer and burial support.' },
        { title: 'Food bank', description: 'Open Tuesdays and Thursdays.' },
        { title: 'New Muslim support', description: 'Classes and mentoring.' }
      ]
    };
  };
})(typeof window !== 'undefined' ? window : this);
