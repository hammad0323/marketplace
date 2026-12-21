-- TAXI 06 - Database schema + default content
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS admins (
  id INT AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(60) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS settings (
  skey VARCHAR(80) PRIMARY KEY,
  svalue TEXT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS slides (
  id INT AUTO_INCREMENT PRIMARY KEY,
  heading VARCHAR(255) NOT NULL,
  subheading TEXT,
  tagline VARCHAR(150) DEFAULT '',
  bg_image VARCHAR(255) DEFAULT '',
  btn1_text VARCHAR(80) DEFAULT '',
  btn1_link VARCHAR(255) DEFAULT '',
  btn2_text VARCHAR(80) DEFAULT '',
  btn2_link VARCHAR(255) DEFAULT '',
  text_align VARCHAR(10) DEFAULT 'left',
  overlay TINYINT DEFAULT 55,
  sort_order INT DEFAULT 0,
  is_active TINYINT(1) DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS sections (
  id INT AUTO_INCREMENT PRIMARY KEY,
  skey VARCHAR(40) NOT NULL UNIQUE,
  label VARCHAR(80) NOT NULL,
  title VARCHAR(255) DEFAULT '',
  subtitle VARCHAR(255) DEFAULT '',
  body TEXT,
  image VARCHAR(255) DEFAULT '',
  items MEDIUMTEXT,
  btn_text VARCHAR(80) DEFAULT '',
  btn_link VARCHAR(255) DEFAULT '',
  is_active TINYINT(1) DEFAULT 1,
  sort_order INT DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS services (
  id INT AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(150) NOT NULL,
  slug VARCHAR(160) NOT NULL UNIQUE,
  icon VARCHAR(60) DEFAULT 'bi-taxi-front',
  short_desc VARCHAR(255) DEFAULT '',
  description TEXT,
  image VARCHAR(255) DEFAULT '',
  meta_title VARCHAR(255) DEFAULT '',
  meta_desc VARCHAR(300) DEFAULT '',
  sort_order INT DEFAULT 0,
  is_active TINYINT(1) DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS testimonials (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  location VARCHAR(100) DEFAULT '',
  rating TINYINT DEFAULT 5,
  text TEXT NOT NULL,
  sort_order INT DEFAULT 0,
  is_active TINYINT(1) DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS pages_seo (
  page VARCHAR(60) PRIMARY KEY,
  label VARCHAR(80) DEFAULT '',
  meta_title VARCHAR(255) DEFAULT '',
  meta_desc VARCHAR(320) DEFAULT '',
  meta_keywords VARCHAR(320) DEFAULT '',
  og_image VARCHAR(255) DEFAULT '',
  in_sitemap TINYINT(1) DEFAULT 1,
  changefreq VARCHAR(10) DEFAULT 'monthly',
  priority VARCHAR(4) DEFAULT '0.8'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------- Default settings ----------
INSERT IGNORE INTO settings (skey, svalue) VALUES
('site_name','Taxi 06'),
('owner_name','Madjid Haddadi'),
('tagline','À votre service, en toute confiance !'),
('phone','819 550-6240'),
('phone_raw','+18195506240'),
('email','taxi07896@gmail.com'),
('address','Val-d''Or, QC'),
('region','Val-d''Or et alentour · Abitibi-Témiscamingue'),
('hours','7 sur 7 · 24 h / 24'),
('values_line','Ponctuel • Sécuritaire • Fiable'),
('facebook_url','https://www.facebook.com/p/taxi06-61595856114500/'),
('instagram_url',''),
('logo','assets/img/logo-transparent.png'),
('favicon','assets/img/favicon.png'),
('active_design','1'),
('footer_about','Taxi 06 offre un service de taxi ponctuel, sécuritaire et fiable à Val-d''Or et partout en Abitibi-Témiscamingue : courses locales, rendez-vous, commissions et trajets interurbains.'),
('map_embed','https://www.google.com/maps?q=Val-d%27Or,+QC&output=embed'),
('ga_id',''),
('google_verification',''),
('og_image','assets/img/business-card.jpg'),
('seo_default_title','Taxi 06 | Taxi à Val-d''Or 24/7 – Abitibi-Témiscamingue'),
('seo_default_desc','Taxi 06 à Val-d''Or : courses locales, rendez-vous, commissions et trajets interurbains en Abitibi-Témiscamingue. Appelez ou textez le 819 550-6240, 24/7.'),
('seo_keywords','taxi Val-d''Or, taxi Abitibi, taxi 24/7, taxi Rouyn-Noranda, taxi Amos, transport interurbain, Taxi 06'),
('price_range','$$'),
('robots_txt',''),
('topbar_text','Réservation 24/7 par appel ou texto'),
('menu_items','[{"label":"Accueil","link":"#"},{"label":"À propos","link":"#"},{"label":"Services","link":"#"},{"label":"Zone desservie","link":"#"},{"label":"Contact","link":"#"}]'),
('menu_disabled','1'),
('booking_notice','Pour une réponse immédiate, appelez ou textez le 819 550-6240.');

-- ---------- Carousel ----------
INSERT INTO slides (heading, subheading, tagline, bg_image, btn1_text, btn1_link, btn2_text, btn2_link, text_align, overlay, sort_order) VALUES
('Votre taxi à Val-d''Or, 24 h sur 24','Courses locales, rendez-vous, commissions et trajets interurbains partout en Abitibi-Témiscamingue.','Taxi 06 · 7 sur 7','assets/img/hero-1.jpg','Appeler maintenant','tel:+18195506240','Réserver en ligne','#','left',55,1),
('Ponctuel. Sécuritaire. Fiable.','Un chauffeur courtois qui arrive à l''heure, chaque fois. Appelez ou textez pour vérifier la disponibilité.','Service de confiance','assets/img/hero-2.jpg','Envoyer un texto','sms:+18195506240','Nos services','#','center',60,2),
('Trajets interurbains en Abitibi','Rouyn-Noranda, Amos, Malartic, Senneterre, La Sarre… On vous y conduit en tout confort.','Longue distance','assets/img/hero-3.jpg','Demander un prix','#','Zone desservie','#','left',55,3);

-- ---------- Home page sections ----------
INSERT INTO sections (skey,label,title,subtitle,body,image,items,btn_text,btn_link,sort_order) VALUES
('about','About / Welcome','Votre chauffeur de confiance à Val-d''Or','Bienvenue chez Taxi 06','Taxi 06, c''est un service de taxi local dirigé par Madjid Haddadi. Que ce soit pour aller au travail, à un rendez-vous médical, faire vos commissions ou voyager vers une autre ville de la région, nous vous offrons un transport ponctuel, propre et sécuritaire.\n\nNos clients apprécient surtout la rapidité de prise en charge et l''accueil chaleureux et accommodant.','assets/img/business-card.jpg','[{"icon":"bi-check2-circle","title":"Chauffeur local expérimenté","text":""},{"icon":"bi-check2-circle","title":"Véhicule propre et confortable","text":""},{"icon":"bi-check2-circle","title":"Réservation par appel ou texto","text":""},{"icon":"bi-check2-circle","title":"Disponible 7 jours sur 7","text":""}]','En savoir plus','#',1),
('services','Services','Nos services de taxi','Ce que nous faisons','Un service complet pour tous vos déplacements à Val-d''Or et dans les environs.','','[]','Tous les services','#',2),
('why','Why choose us + stats','Pourquoi choisir Taxi 06 ?','Nos engagements','','assets/img/why.jpg','[{"icon":"bi-alarm","title":"Ponctuel","text":"Prise en charge rapide et à l''heure, pour ne jamais manquer un rendez-vous."},{"icon":"bi-shield-check","title":"Sécuritaire","text":"Conduite prudente et véhicule entretenu, été comme hiver."},{"icon":"bi-hand-thumbs-up","title":"Fiable","text":"Un service constant sur lequel vous pouvez compter, jour et nuit."},{"icon":"bi-emoji-smile","title":"Courtois","text":"Un accueil amical et accommodant, à l''écoute de vos besoins."}]','','',3),
('stats','Counters / Stats','','','','','[{"icon":"bi-clock-history","title":"24/7","text":"Disponibilité"},{"icon":"bi-calendar-week","title":"7/7","text":"Jours par semaine"},{"icon":"bi-geo","title":"10+","text":"Villes desservies"},{"icon":"bi-star-fill","title":"5★","text":"Service apprécié"}]','','',4),
('steps','How to book','Réserver est simple','En 3 étapes','','','[{"icon":"bi-telephone-outbound","title":"Appelez ou textez","text":"Contactez-nous au 819 550-6240, 24 h sur 24."},{"icon":"bi-geo-alt","title":"Indiquez votre trajet","text":"Lieu de prise en charge, destination et heure souhaitée."},{"icon":"bi-taxi-front","title":"Montez à bord","text":"Votre chauffeur arrive à l''heure. Bon voyage !"}]','Réserver maintenant','#',5),
('area','Service area','Zone desservie','Val-d''Or et alentour','Basés à Val-d''Or, nous desservons toute la région de l''Abitibi-Témiscamingue pour vos trajets locaux et interurbains.','assets/img/area.jpg','[{"icon":"bi-geo-alt-fill","title":"Val-d''Or","text":""},{"icon":"bi-geo-alt-fill","title":"Rouyn-Noranda","text":""},{"icon":"bi-geo-alt-fill","title":"Amos","text":""},{"icon":"bi-geo-alt-fill","title":"Malartic","text":""},{"icon":"bi-geo-alt-fill","title":"Senneterre","text":""},{"icon":"bi-geo-alt-fill","title":"La Sarre","text":""},{"icon":"bi-geo-alt-fill","title":"Louvicourt","text":""},{"icon":"bi-geo-alt-fill","title":"Rivière-Héva","text":""},{"icon":"bi-geo-alt-fill","title":"Ville-Marie","text":""},{"icon":"bi-geo-alt-fill","title":"Aéroport de Val-d''Or","text":""}]','Demander un trajet','#',6),
('testimonials','Testimonials','Ce que disent nos clients','Avis clients','','','[]','','',7),
('cta','Call to action','Besoin d''un taxi maintenant ?','Disponible 24/7','Appelez ou textez-nous pour vérifier la disponibilité et réserver votre course.','assets/img/cta.jpg','[]','Appeler le 819 550-6240','tel:+18195506240',8);

-- ---------- Services ----------
INSERT INTO services (title,slug,icon,short_desc,description,image,sort_order) VALUES
('Courses locales','courses-locales','bi-taxi-front','Déplacements rapides partout dans Val-d''Or : travail, école, sorties.','Besoin de vous déplacer en ville ? Taxi 06 vous conduit partout à Val-d''Or et dans les environs : travail, école, centre commercial, restaurants, sorties entre amis. Prise en charge rapide, 24 h sur 24.','',1),
('Rendez-vous médicaux','rendez-vous','bi-heart-pulse','Arrivez à l''heure à vos rendez-vous à l''hôpital, clinique ou bureau.','Nous vous conduisons à vos rendez-vous médicaux, professionnels ou administratifs et pouvons revenir vous chercher. Un service ponctuel et attentionné, idéal pour les aînés.','',2),
('Commissions','commissions','bi-bag-check','Épicerie, pharmacie, banque : on s''occupe du transport.','Faites vos commissions en toute simplicité : épicerie, pharmacie, banque ou bureau de poste. Votre chauffeur vous attend et vous aide avec vos sacs.','',3),
('Trajets interurbains','trajets-interurbains','bi-signpost-split','Voyagez vers toutes les villes de l''Abitibi-Témiscamingue.','Rouyn-Noranda, Amos, Malartic, Senneterre, La Sarre, Ville-Marie… Taxi 06 assure vos trajets interurbains en tout confort. Contactez-nous pour connaître le prix.','',4),
('Transport aéroport','transport-aeroport','bi-airplane','Aller-retour vers l''aéroport régional de Val-d''Or.','Ne manquez jamais votre vol. Nous assurons vos transferts vers et depuis l''aéroport de Val-d''Or, avec aide pour vos bagages.','',5),
('Service 24/7','service-24-7','bi-moon-stars','De jour comme de nuit, 7 jours sur 7.','Tôt le matin, tard le soir ou la fin de semaine, Taxi 06 est disponible. Appelez ou textez le 819 550-6240 en tout temps.','',6);

-- ---------- Testimonials (SAMPLE TEXT - replace with your real reviews in Admin > Testimonials) ----------
INSERT INTO testimonials (name,location,rating,text,sort_order) VALUES
('Client','Val-d''Or',5,'Prise en charge très rapide et chauffeur très sympathique. Je recommande !',1),
('Cliente','Val-d''Or',5,'Service ponctuel pour mes rendez-vous médicaux. Toujours accommodant et à l''écoute.',2),
('Client','Rouyn-Noranda',5,'Trajet interurbain confortable et sécuritaire, même en hiver. Merci Taxi 06 !',3);

-- ---------- SEO per page ----------
INSERT IGNORE INTO pages_seo (page,label,meta_title,meta_desc,meta_keywords,changefreq,priority) VALUES
('home','Home page','Taxi 06 | Taxi à Val-d''Or 24/7 – Abitibi-Témiscamingue','Taxi 06 à Val-d''Or : courses locales, rendez-vous, commissions et trajets interurbains. Appelez ou textez le 819 550-6240, 24/7.','taxi Val-d''Or, taxi 24/7, taxi Abitibi-Témiscamingue','weekly','1.0');
