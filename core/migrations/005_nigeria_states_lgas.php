<?php
/**
 * Migration: Nigerian States & Local Government Areas
 *
 * Run via: php core/migrate.php   (or open /migrate?key=<MIGRATE_KEY>)
 *
 * WHY
 * ---
 * State of Origin / LGA were free-text inputs on every portal form
 * (manage/students/add|edit, manage/staff/add|edit). Free text produced
 * "Oyo", "oyo", "Oyo State", "Oyo." as four different values, so reporting
 * and filtering by state were impossible.
 *
 * These two tables are the single source of truth for the cascading
 * State -> LGA dropdowns rendered by includes/ng_location_select.php.
 *
 * Columns are stored as plain VARCHAR (NOT ENUM) on purpose: the existing
 * student_contact / staff_contact columns are VARCHAR, so legacy free-text
 * values keep working and no data migration is required.
 *
 * Idempotent: CREATE TABLE IF NOT EXISTS + INSERT IGNORE on a unique
 * (state_id, name) key. Safe to run on every deployment.
 */

require_once __DIR__ . '/../Database.php';

$ngDb = new Database();

/* -------------------------------------------------------------------------
 * 1. Table definitions
 * ---------------------------------------------------------------------- */

$ngDb->query("CREATE TABLE IF NOT EXISTS `states` (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    name          VARCHAR(100) NOT NULL,
    code          VARCHAR(10)  NOT NULL,
    capital       VARCHAR(100) NULL DEFAULT NULL,
    geo_zone      VARCHAR(50)  NULL DEFAULT NULL,
    is_active     TINYINT(1)   NOT NULL DEFAULT 1,
    display_order INT          NOT NULL DEFAULT 0,
    created_at    TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_state_name (name),
    UNIQUE KEY uq_state_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$ngDb->execute();

$ngDb->query("CREATE TABLE IF NOT EXISTS `lgas` (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    state_id      INT          NOT NULL,
    name          VARCHAR(120) NOT NULL,
    is_active     TINYINT(1)   NOT NULL DEFAULT 1,
    display_order INT          NOT NULL DEFAULT 0,
    created_at    TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_lga_state_name (state_id, name),
    KEY idx_lga_state (state_id),
    CONSTRAINT fk_lgas_state FOREIGN KEY (state_id)
        REFERENCES `states` (id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$ngDb->execute();

/* -------------------------------------------------------------------------
 * 2. The 36 states + FCT
 *    key => [code, capital, geo-political zone]
 * ---------------------------------------------------------------------- */

$ngStates = [
    'Abia'         => ['AB', 'Umuahia',        'South East'],
    'Adamawa'      => ['AD', 'Yola',           'North East'],
    'Akwa Ibom'    => ['AK', 'Uyo',            'South South'],
    'Anambra'      => ['AN', 'Awka',           'South East'],
    'Bauchi'       => ['BA', 'Bauchi',         'North East'],
    'Bayelsa'      => ['BY', 'Yenagoa',        'South South'],
    'Benue'        => ['BE', 'Makurdi',        'North Central'],
    'Borno'        => ['BO', 'Maiduguri',      'North East'],
    'Cross River'  => ['CR', 'Calabar',        'South South'],
    'Delta'        => ['DE', 'Asaba',          'South South'],
    'Ebonyi'       => ['EB', 'Abakaliki',      'South East'],
    'Edo'          => ['ED', 'Benin City',     'South South'],
    'Ekiti'        => ['EK', 'Ado-Ekiti',      'South West'],
    'Enugu'        => ['EN', 'Enugu',          'South East'],
    'FCT Abuja'    => ['FC', 'Abuja',          'North Central'],
    'Gombe'        => ['GO', 'Gombe',          'North East'],
    'Imo'          => ['IM', 'Owerri',         'South East'],
    'Jigawa'       => ['JI', 'Dutse',          'North West'],
    'Kaduna'       => ['KD', 'Kaduna',         'North West'],
    'Kano'         => ['KN', 'Kano',           'North West'],
    'Katsina'      => ['KT', 'Katsina',        'North West'],
    'Kebbi'        => ['KE', 'Birnin Kebbi',   'North West'],
    'Kogi'         => ['KO', 'Lokoja',         'North Central'],
    'Kwara'        => ['KW', 'Ilorin',         'North Central'],
    'Lagos'        => ['LA', 'Ikeja',          'South West'],
    'Nasarawa'     => ['NA', 'Lafia',          'North Central'],
    'Niger'        => ['NI', 'Minna',          'North Central'],
    'Ogun'         => ['OG', 'Abeokuta',       'South West'],
    'Ondo'         => ['ON', 'Akure',          'South West'],
    'Osun'         => ['OS', 'Osogbo',         'South West'],
    'Oyo'          => ['OY', 'Ibadan',         'South West'],
    'Plateau'      => ['PL', 'Jos',            'North Central'],
    'Rivers'       => ['RI', 'Port Harcourt',  'South South'],
    'Sokoto'       => ['SO', 'Sokoto',         'North West'],
    'Taraba'       => ['TA', 'Jalingo',        'North East'],
    'Yobe'         => ['YO', 'Damaturu',       'North East'],
    'Zamfara'      => ['ZA', 'Gusau',          'North West'],
];

/* -------------------------------------------------------------------------
 * 3. Local Government Areas (all 774)
 * ---------------------------------------------------------------------- */

$ngLgas = [
    'Abia' => [
        'Aba North', 'Aba South', 'Arochukwu', 'Bende', 'Ikwuano',
        'Isiala Ngwa North', 'Isiala Ngwa South', 'Isuikwuato', 'Obi Ngwa',
        'Ohafia', 'Osisioma', 'Ugwunagbo', 'Ukwa East', 'Ukwa West',
        'Umuahia North', 'Umuahia South', 'Umu Nneochi',
    ],
    'Adamawa' => [
        'Demsa', 'Fufore', 'Ganye', 'Girei', 'Gombi', 'Guyuk', 'Hong',
        'Jada', 'Lamurde', 'Madagali', 'Maiha', 'Mayo Belwa', 'Michika',
        'Mubi North', 'Mubi South', 'Numan', 'Shelleng', 'Song', 'Toungo',
        'Yola North', 'Yola South',
    ],
    'Akwa Ibom' => [
        'Abak', 'Eastern Obolo', 'Eket', 'Esit Eket', 'Essien Udim',
        'Etim Ekpo', 'Etinan', 'Ibeno', 'Ibesikpo Asutan', 'Ibiono Ibom',
        'Ika', 'Ikono', 'Ikot Abasi', 'Ikot Ekpene', 'Ini', 'Itu',
        'Mbo', 'Mkpat Enin', 'Nsit Atai', 'Nsit Ibom', 'Nsit Ubium',
        'Obot Akara', 'Okobo', 'Onna', 'Oron', 'Oruk Anam', 'Udung Uko',
        'Ukanafun', 'Uruan', 'Urue Offong/Oruko', 'Uyo',
    ],
    'Anambra' => [
        'Aguata', 'Anambra East', 'Anambra West', 'Anaocha', 'Awka North',
        'Awka South', 'Ayamelum', 'Dunukofia', 'Ekwusigo', 'Idemili North',
        'Idemili South', 'Ihiala', 'Njikoka', 'Nnewi North', 'Nnewi South',
        'Ogbaru', 'Onitsha North', 'Onitsha South', 'Orumba North',
        'Orumba South', 'Oyi',
    ],
    'Bauchi' => [
        'Alkaleri', 'Bauchi', 'Bogoro', 'Damban', 'Darazo', 'Dass',
        'Gamawa', 'Ganjuwa', 'Giade', 'Itas/Gadau', "Jama'are", 'Katagum',
        'Kirfi', 'Misau', 'Ningi', 'Shira', 'Tafawa Balewa', 'Toro',
        'Warji', 'Zaki',
    ],
    'Bayelsa' => [
        'Brass', 'Ekeremor', 'Kolokuma/Opokuma', 'Nembe', 'Ogbia',
        'Sagbama', 'Southern Ijaw', 'Yenagoa',
    ],
    'Benue' => [
        'Ado', 'Agatu', 'Apa', 'Buruku', 'Gboko', 'Guma', 'Gwer East',
        'Gwer West', 'Katsina-Ala', 'Konshisha', 'Kwande', 'Logo',
        'Makurdi', 'Obi', 'Ogbadibo', 'Ohimini', 'Oju', 'Okpokwu',
        'Otukpo', 'Tarka', 'Ukum', 'Ushongo', 'Vandeikya',
    ],
    'Borno' => [
        'Abadam', 'Askira/Uba', 'Bama', 'Bayo', 'Biu', 'Chibok', 'Damboa',
        'Dikwa', 'Gubio', 'Guzamala', 'Gwoza', 'Hawul', 'Jere', 'Kaga',
        'Kala/Balge', 'Konduga', 'Kukawa', 'Kwaya Kusar', 'Mafa',
        'Magumeri', 'Maiduguri', 'Marte', 'Mobbar', 'Monguno', 'Ngala',
        'Nganzai', 'Shani',
    ],
    'Cross River' => [
        'Abi', 'Akamkpa', 'Akpabuyo', 'Bakassi', 'Bekwarra', 'Biase',
        'Boki', 'Calabar Municipal', 'Calabar South', 'Etung', 'Ikom',
        'Obanliku', 'Obubra', 'Obudu', 'Odukpani', 'Ogoja', 'Yakuur',
        'Yala',
    ],
    'Delta' => [
        'Aniocha North', 'Aniocha South', 'Bomadi', 'Burutu', 'Ethiope East',
        'Ethiope West', 'Ika North East', 'Ika South', 'Isoko North',
        'Isoko South', 'Ndokwa East', 'Ndokwa West', 'Okpe', 'Oshimili North',
        'Oshimili South', 'Patani', 'Sapele', 'Udu', 'Ughelli North',
        'Ughelli South', 'Ukwuani', 'Uvwie', 'Warri North', 'Warri South',
        'Warri South West',
    ],
    'Ebonyi' => [
        'Abakaliki', 'Afikpo North', 'Afikpo South', 'Ebonyi', 'Ezza North',
        'Ezza South', 'Ikwo', 'Ishielu', 'Ivo', 'Izzi', 'Ohaozara',
        'Ohaukwu', 'Onicha',
    ],
    'Edo' => [
        'Akoko-Edo', 'Egor', 'Esan Central', 'Esan North-East',
        'Esan South-East', 'Esan West', 'Etsako Central', 'Etsako East',
        'Etsako West', 'Igueben', 'Ikpoba-Okha', 'Orhionmwon', 'Oredo',
        'Ovia North-East', 'Ovia South-West', 'Owan East', 'Owan West',
        'Uhunmwonde',
    ],
    'Ekiti' => [
        'Ado-Ekiti', 'Efon', 'Ekiti East', 'Ekiti South-West', 'Ekiti West',
        'Emure', 'Gbonyin', 'Ido-Osi', 'Ijero', 'Ikere', 'Ikole', 'Ilejemeje',
        'Irepodun/Ifelodun', 'Ise/Orun', 'Moba', 'Oye',
    ],
    'Enugu' => [
        'Aninri', 'Awgu', 'Enugu East', 'Enugu North', 'Enugu South',
        'Ezeagu', 'Igbo Etiti', 'Igbo Eze North', 'Igbo Eze South',
        'Isi Uzo', 'Nkanu East', 'Nkanu West', 'Nsukka', 'Oji River',
        'Udenu', 'Udi', 'Uzo Uwani',
    ],
    'FCT Abuja' => [
        'Abaji', 'Bwari', 'Gwagwalada', 'Kuje', 'Kwali',
        'Municipal Area Council',
    ],
    'Gombe' => [
        'Akko', 'Balanga', 'Billiri', 'Dukku', 'Funakaye', 'Gombe',
        'Kaltungo', 'Kwami', 'Nafada', 'Shongom', 'Yamaltu/Deba',
    ],
    'Imo' => [
        'Aboh Mbaise', 'Ahiazu Mbaise', 'Ehime Mbano', 'Ezinihitte Mbaise',
        'Ideato North', 'Ideato South', 'Ihitte/Uboma', 'Ikeduru',
        'Isiala Mbano', 'Isu', 'Mbaitoli', 'Ngor Okpala', 'Njaba',
        'Nkwerre', 'Nwangele', 'Obowo', 'Oguta', 'Ohaji/Egbema', 'Okigwe',
        'Orlu', 'Orsu', 'Oru East', 'Oru West', 'Owerri Municipal',
        'Owerri North', 'Owerri West', 'Unuimo',
    ],
    'Jigawa' => [
        'Auyo', 'Babura', 'Biriniwa', 'Birnin Kudu', 'Buji', 'Dutse',
        'Gagarawa', 'Garki', 'Gumel', 'Guri', 'Gwaram', 'Gwiwa', 'Hadejia',
        'Jahun', 'Kafin Hausa', 'Kaugama', 'Kazaure', 'Kiri Kasama',
        'Kiyawa', 'Maigatari', 'Malam Madori', 'Miga', 'Ringim', 'Roni',
        'Sule Tankarkar', 'Taura', 'Yankwashi',
    ],
    'Kaduna' => [
        'Birnin Gwari', 'Chikun', 'Giwa', 'Igabi', 'Ikara', 'Jaba',
        "Jema'a", 'Kachia', 'Kaduna North', 'Kaduna South', 'Kagarko',
        'Kajuru', 'Kaura', 'Kauru', 'Kubau', 'Kudan', 'Lere', 'Makarfi',
        'Sabon Gari', 'Sanga', 'Soba', 'Zangon Kataf', 'Zaria',
    ],
    'Kano' => [
        'Ajingi', 'Albasu', 'Bagwai', 'Bebeji', 'Bichi', 'Bunkure',
        'Dala', 'Dambatta', 'Dawakin Kudu', 'Dawakin Tofa', 'Doguwa',
        'Fagge', 'Gabasawa', 'Garko', 'Garun Mallam', 'Gaya', 'Gezawa',
        'Gwale', 'Gwarzo', 'Kabo', 'Kano Municipal', 'Karaye', 'Kibiya',
        'Kiru', 'Kumbotso', 'Kunchi', 'Kura', 'Madobi', 'Makoda',
        'Minjibir', 'Nasarawa', 'Rano', 'Rimin Gado', 'Rogo', 'Shanono',
        'Sumaila', 'Takai', 'Tarauni', 'Tofa', 'Tsanyawa', 'Tudun Wada',
        'Ungogo', 'Warawa', 'Wudil',
    ],
    'Katsina' => [
        'Bakori', 'Batagarawa', 'Batsari', 'Baure', 'Bindawa', 'Charanchi',
        'Dandume', 'Danja', 'Dan Musa', 'Daura', 'Dutsi', 'Dutsin Ma',
        'Faskari', 'Funtua', 'Ingawa', 'Jibia', 'Kafur', 'Kaita', 'Kankara',
        'Kankia', 'Katsina', 'Kurfi', 'Kusada', 'Mai Adua', 'Malumfashi',
        'Mani', 'Mashi', 'Matazu', 'Musawa', 'Rimi', 'Sabuwa', 'Safana',
        'Sandamu', 'Zango',
    ],
    'Kebbi' => [
        'Aleiro', 'Arewa Dandi', 'Argungu', 'Augie', 'Bagudo', 'Birnin Kebbi',
        'Bunza', 'Dandi', 'Fakai', 'Gwandu', 'Jega', 'Kalgo', 'Koko/Besse',
        'Maiyama', 'Ngaski', 'Sakaba', 'Shanga', 'Suru', 'Wasagu/Danko',
        'Yauri', 'Zuru',
    ],
    'Kogi' => [
        'Adavi', 'Ajaokuta', 'Ankpa', 'Bassa', 'Dekina', 'Ibaji', 'Idah',
        'Igalamela/Odolu', 'Ijumu', 'Kabba/Bunu', 'Kogi', 'Lokoja',
        'Mopa-Muro', 'Ofu', 'Ogori/Magongo', 'Okehi', 'Okene', 'Olamaboro',
        'Omala', 'Yagba East', 'Yagba West',
    ],
    'Kwara' => [
        'Asa', 'Baruten', 'Edu', 'Ekiti', 'Ifelodun', 'Ilorin East',
        'Ilorin South', 'Ilorin West', 'Irepodun', 'Isin', 'Kaiama',
        'Moro', 'Offa', 'Oke-Ero', 'Oyun', 'Pategi',
    ],
    'Lagos' => [
        'Agege', 'Ajeromi-Ifelodun', 'Alimosho', 'Amuwo-Odofin', 'Apapa',
        'Badagry', 'Epe', 'Eti-Osa', 'Ibeju-Lekki', 'Ifako-Ijaiye', 'Ikeja',
        'Ikorodu', 'Kosofe', 'Lagos Island', 'Lagos Mainland', 'Mushin',
        'Ojo', 'Oshodi-Isolo', 'Shomolu', 'Surulere',
    ],
    'Nasarawa' => [
        'Akwanga', 'Awe', 'Doma', 'Karu', 'Keana', 'Keffi', 'Kokona',
        'Lafia', 'Nasarawa', 'Nasarawa Egon', 'Obi', 'Toto', 'Wamba',
    ],
    'Niger' => [
        'Agaie', 'Agwara', 'Bida', 'Borgu', 'Bosso', 'Chanchaga', 'Edati',
        'Gbako', 'Gurara', 'Katcha', 'Kontagora', 'Lapai', 'Lavun',
        'Magama', 'Mariga', 'Mashegu', 'Mokwa', 'Moya', 'Paikoro', 'Rafi',
        'Rijau', 'Shiroro', 'Suleja', 'Tafa', 'Wushishi',
    ],
    'Ogun' => [
        'Abeokuta North', 'Abeokuta South', 'Ado-Odo/Ota', 'Egbado North',
        'Egbado South', 'Ewekoro', 'Ifo', 'Ijebu East', 'Ijebu North',
        'Ijebu North East', 'Ijebu Ode', 'Ikenne', 'Imeko Afon',
        'Ipokia', 'Obafemi Owode', 'Odeda', 'Odogbolu', 'Ogun Waterside',
        'Remo North', 'Shagamu',
    ],
    'Ondo' => [
        'Akoko North-East', 'Akoko North-West', 'Akoko South-East',
        'Akoko South-West', 'Akure North', 'Akure South', 'Ese Odo', 'Idanre',
        'Ifedore', 'Ilaje', 'Ile Oluji/Okeigbo', 'Irele', 'Odigbo', 'Okitipupa',
        'Ondo East', 'Ondo West', 'Ose', 'Owo',
    ],
    'Osun' => [
        'Aiyedaade', 'Aiyedire', 'Atakunmosa East', 'Atakunmosa West',
        'Boluwaduro', 'Boripe', 'Ede North', 'Ede South', 'Egbedore', 'Ejigbo',
        'Ife Central', 'Ife East', 'Ife North', 'Ife South', 'Ifedayo',
        'Ifelodun', 'Ila', 'Ilesa East', 'Ilesa West', 'Irepodun', 'Irewole',
        'Isokan', 'Iwo', 'Obokun', 'Odo Otin', 'Ola Oluwa', 'Olorunda',
        'Oriade', 'Orolu', 'Osogbo',
    ],
    'Oyo' => [
        'Afijio', 'Akinyele', 'Atiba', 'Atisbo', 'Egbeda', 'Ibadan North',
        'Ibadan North-East', 'Ibadan North-West', 'Ibadan South-East',
        'Ibadan South-West', 'Ibarapa Central', 'Ibarapa East',
        'Ibarapa North', 'Ido', 'Irepo', "Iseyin", 'Itesiwaju', 'Iwajowa',
        'Kajola', 'Lagelu', 'Ogbomosho North', 'Ogbomosho South', 'Ogo Oluwa',
        'Olorunsogo', 'Oluyole', 'Ona Ara', 'Orelope', 'Ori Ire', 'Oyo East',
        'Oyo West', 'Saki East', 'Saki West', 'Surulere',
    ],
    'Plateau' => [
        'Barkin Ladi', 'Bassa', 'Bokkos', 'Jos East', 'Jos North', 'Jos South',
        'Kanam', 'Kanke', 'Langtang North', 'Langtang South', 'Mangu',
        'Mikang', 'Pankshin', 'Quaan Pan', 'Riyom', 'Shendam', 'Wase',
    ],
    'Rivers' => [
        'Abua/Odual', 'Ahoada East', 'Ahoada West', 'Akuku-Toru', 'Andoni',
        'Asari-Toru', 'Bonny', 'Degema', 'Eleme', 'Emohua', 'Etche',
        'Gokana', 'Ikwerre', 'Khana', 'Obio/Akpor', 'Ogba/Egbema/Ndoni',
        'Ogu/Bolo', 'Okrika', 'Omuma', 'Opobo/Nkoro', 'Oyigbo', 'Port Harcourt',
        'Tai',
    ],
    'Sokoto' => [
        'Binji', 'Bodinga', 'Dange Shuni', 'Gada', 'Goronyo', 'Gudu', 'Gwadabawa',
        'Illela', 'Isa', 'Kebbe', 'Kware', 'Rabah', 'Sabon Birni', 'Shagari',
        'Silame', 'Sokoto North', 'Sokoto South', 'Tambuwal', 'Tangaza',
        'Tureta', 'Wamako', 'Wurno', 'Yabo',
    ],
    'Taraba' => [
        'Ardo Kola', 'Bali', 'Donga', 'Gashaka', 'Gassol', 'Ibi', 'Jalingo',
        'Karim Lamido', 'Kumi', 'Lau', 'Sardauna', 'Takum', 'Ussa',
        'Wukari', 'Yorro', 'Zing',
    ],
    'Yobe' => [
        'Bade', 'Bursari', 'Damaturu', 'Fika', 'Fune', 'Geidam', 'Gujba',
        'Gulani', 'Jakusko', 'Karasuwa', 'Machina', 'Nangere', 'Nguru',
        'Potiskum', 'Tarmuwa', 'Yunusari', 'Yusufari',
    ],
    'Zamfara' => [
        'Anka', 'Bakura', 'Birnin Magaji/Kiyaw', 'Bukkuyum', 'Bungudu',
        'Gummi', 'Gusau', 'Kaura Namoda', 'Maradun', 'Maru', 'Shinkafi',
        'Talata Mafara', 'Tsafe', 'Zurmi',
    ],
];

/* -------------------------------------------------------------------------
 * 4. Seed
 * ---------------------------------------------------------------------- */

$ngPdo = $ngDb->pdo();

$ngInsState = $ngPdo->prepare(
    "INSERT INTO `states` (name, code, capital, geo_zone, display_order)
     VALUES (:name, :code, :capital, :zone, :ord)
     ON DUPLICATE KEY UPDATE
        code = VALUES(code),
        capital = VALUES(capital),
        geo_zone = VALUES(geo_zone),
        display_order = VALUES(display_order)"
);

$ngInsLga = $ngPdo->prepare(
    "INSERT INTO `lgas` (state_id, name, display_order)
     VALUES (:state_id, :name, :ord)
     ON DUPLICATE KEY UPDATE display_order = VALUES(display_order)"
);

$ngStateIds = [];
$ord = 0;
foreach ($ngStates as $name => [$code, $capital, $zone]) {
    $ngInsState->execute([
        ':name'    => $name,
        ':code'    => $code,
        ':capital' => $capital,
        ':zone'    => $zone,
        ':ord'     => $ord++,
    ]);
    $ngStateIds[$name] = (int) $ngPdo->lastInsertId();
}

// ON DUPLICATE updates rather than inserts, so lastInsertId() is 0 for an
// existing row — re-read the ids to be safe on repeat runs.
$ngIdStmt = $ngPdo->query("SELECT id, name FROM `states`");
foreach ($ngIdStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
    $ngStateIds[$row['name']] = (int) $row['id'];
}

$ngLgaCount = 0;
foreach ($ngLgas as $stateName => $list) {
    $stateId = $ngStateIds[$stateName] ?? 0;
    if ($stateId <= 0) {
        continue;
    }
    $lgaOrd = 0;
    foreach ($list as $lgaName) {
        $ngInsLga->execute([
            ':state_id' => $stateId,
            ':name'     => $lgaName,
            ':ord'      => $lgaOrd++,
        ]);
        $ngLgaCount++;
    }
}

echo "Nigeria locations seeded: " . count($ngStateIds) . " states, {$ngLgaCount} LGAs.\n";
