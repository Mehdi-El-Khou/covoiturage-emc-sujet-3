<?php

namespace App\Data;

/**
 * Villes desservies par la plateforme.
 *
 * Liste des chefs-lieux de préfectures / provinces et des principales villes
 * du Maroc (y compris le Sahara), avec leurs noms dans les trois langues de
 * l'interface et leurs coordonnées (WGS84).
 *
 * Ce ne sont pas les 1 500 communes du pays : ce sont les villes où un
 * covoiturage régional a un sens. Les formulaires de recherche et de
 * publication s'appuient sur cette liste.
 *
 * @phpstan-type CityRow array{0: string, 1: string, 2: string, 3: float, 4: float}
 */
final class MoroccanCities
{
    /**
     * @return list<CityRow> [nom FR, nom EN, nom AR, latitude, longitude]
     */
    public static function all(): array
    {
        return [
            // ----- Nord ----------------------------------------------------
            ['Al Hoceima', 'Al Hoceima', 'الحسيمة', 35.2517, -3.9372],
            ['Asilah', 'Asilah', 'أصيلة', 35.4652, -6.0348],
            ['Chefchaouen', 'Chefchaouen', 'شفشاون', 35.1688, -5.2636],
            ['Fnideq', 'Fnideq', 'الفنيدق', 35.8489, -5.3575],
            ['Ksar El Kebir', 'Ksar El Kebir', 'القصر الكبير', 34.9980, -5.9020],
            ['Larache', 'Larache', 'العرائش', 35.1932, -6.1557],
            ['Martil', 'Martil', 'مرتيل', 35.6167, -5.2750],
            ['M\'diq', 'M\'diq', 'المضيق', 35.6858, -5.3250],
            ['Nador', 'Nador', 'الناظور', 35.1681, -2.9273],
            ['Ouezzane', 'Ouezzane', 'وزان', 34.7958, -5.5792],
            ['Tanger', 'Tangier', 'طنجة', 35.7595, -5.8340],
            ['Tétouan', 'Tetouan', 'تطوان', 35.5785, -5.3684],

            // ----- Nord-Ouest / Gharb --------------------------------------
            ['Kénitra', 'Kenitra', 'القنيطرة', 34.2610, -6.5802],
            ['Sidi Kacem', 'Sidi Kacem', 'سيدي قاسم', 34.2214, -5.7073],
            ['Sidi Slimane', 'Sidi Slimane', 'سيدي سليمان', 34.2648, -5.9250],
            ['Souk El Arbaa', 'Souk El Arbaa', 'سوق الأربعاء', 34.6880, -5.9930],

            // ----- Rabat – Salé – Kénitra ---------------------------------
            ['Rabat', 'Rabat', 'الرباط', 34.0209, -6.8416],
            ['Salé', 'Sale', 'سلا', 34.0531, -6.7985],
            ['Témara', 'Temara', 'تمارة', 33.9286, -6.9066],
            ['Skhirat', 'Skhirat', 'الصخيرات', 33.8520, -7.0310],
            ['Khémisset', 'Khemisset', 'الخميسات', 33.8240, -6.0660],

            // ----- Casablanca – Settat -------------------------------------
            ['Casablanca', 'Casablanca', 'الدار البيضاء', 33.5731, -7.5898],
            ['Mohammedia', 'Mohammedia', 'المحمدية', 33.6860, -7.3830],
            ['Benslimane', 'Benslimane', 'بن سليمان', 33.6120, -7.1210],
            ['Berrechid', 'Berrechid', 'برشيد', 33.2650, -7.5880],
            ['Settat', 'Settat', 'سطات', 33.0010, -7.6160],
            ['El Jadida', 'El Jadida', 'الجديدة', 33.2316, -8.5007],
            ['Azemmour', 'Azemmour', 'أزمور', 33.2890, -8.3430],
            ['Sidi Bennour', 'Sidi Bennour', 'سيدي بنور', 32.6520, -8.4280],

            // ----- Fès – Meknès --------------------------------------------
            ['Fès', 'Fez', 'فاس', 34.0331, -5.0003],
            ['Meknès', 'Meknes', 'مكناس', 33.8935, -5.5473],
            ['Ifrane', 'Ifrane', 'إفران', 33.5228, -5.1100],
            ['Azrou', 'Azrou', 'أزرو', 33.4340, -5.2220],
            ['Sefrou', 'Sefrou', 'صفرو', 33.8300, -4.8380],
            ['Taza', 'Taza', 'تازة', 34.2140, -4.0090],
            ['Taounate', 'Taounate', 'تاونات', 34.5360, -4.6400],
            ['Boulemane', 'Boulemane', 'بولمان', 33.3630, -4.7300],
            ['Moulay Yacoub', 'Moulay Yacoub', 'مولاي يعقوب', 34.0880, -5.1810],
            ['El Hajeb', 'El Hajeb', 'الحاجب', 33.6980, -5.3710],

            // ----- Oriental ------------------------------------------------
            ['Oujda', 'Oujda', 'وجدة', 34.6814, -1.9086],
            ['Berkane', 'Berkane', 'بركان', 34.9200, -2.3200],
            ['Taourirt', 'Taourirt', 'تاوريرت', 34.4070, -2.8970],
            ['Jerada', 'Jerada', 'جرادة', 34.3110, -2.1600],
            ['Figuig', 'Figuig', 'فجيج', 32.1090, -1.2280],
            ['Guercif', 'Guercif', 'جرسيف', 34.2300, -3.3530],
            ['Driouch', 'Driouch', 'الدريوش', 34.9810, -3.3880],

            // ----- Béni Mellal – Khénifra ----------------------------------
            ['Béni Mellal', 'Beni Mellal', 'بني ملال', 32.3373, -6.3498],
            ['Khénifra', 'Khenifra', 'خنيفرة', 32.9390, -5.6680],
            ['Khouribga', 'Khouribga', 'خريبكة', 32.8810, -6.9060],
            ['Fquih Ben Salah', 'Fquih Ben Salah', 'الفقيه بن صالح', 32.5010, -6.6910],
            ['Azilal', 'Azilal', 'أزيلال', 31.9620, -6.5710],
            ['Kasba Tadla', 'Kasba Tadla', 'قصبة تادلة', 32.5980, -6.2680],

            // ----- Marrakech – Safi ----------------------------------------
            ['Marrakech', 'Marrakesh', 'مراكش', 31.6295, -7.9811],
            ['Safi', 'Safi', 'آسفي', 32.2994, -9.2372],
            ['Essaouira', 'Essaouira', 'الصويرة', 31.5085, -9.7595],
            ['Chichaoua', 'Chichaoua', 'شيشاوة', 31.5427, -8.7660],
            ['El Kelaa des Sraghna', 'El Kelaa des Sraghna', 'قلعة السراغنة', 32.0490, -7.4080],
            ['Youssoufia', 'Youssoufia', 'اليوسفية', 32.2460, -8.5290],
            ['Rehamna', 'Rehamna', 'الرحامنة', 32.3000, -7.9500],
            ['Al Haouz', 'Al Haouz', 'الحوز', 31.4000, -7.8000],

            // ----- Drâa – Tafilalet ----------------------------------------
            ['Errachidia', 'Errachidia', 'الرشيدية', 31.9314, -4.4244],
            ['Ouarzazate', 'Ouarzazate', 'ورزازات', 30.9335, -6.9370],
            ['Zagora', 'Zagora', 'زاكورة', 30.3300, -5.8380],
            ['Tinghir', 'Tinghir', 'تنغير', 31.5140, -5.5330],
            ['Midelt', 'Midelt', 'ميدلت', 32.6850, -4.7450],
            ['Rissani', 'Rissani', 'الريصاني', 31.2820, -4.2750],
            ['Merzouga', 'Merzouga', 'مرزوكة', 31.0800, -4.0120],

            // ----- Souss – Massa -------------------------------------------
            ['Agadir', 'Agadir', 'أكادير', 30.4278, -9.5981],
            ['Inezgane', 'Inezgane', 'إنزكان', 30.3550, -9.5380],
            ['Aït Melloul', 'Ait Melloul', 'أيت ملول', 30.3340, -9.4970],
            ['Taroudant', 'Taroudant', 'تارودانت', 30.4703, -8.8770],
            ['Tiznit', 'Tiznit', 'تزنيت', 29.6974, -9.7316],
            ['Chtouka Aït Baha', 'Chtouka Ait Baha', 'اشتوكة آيت باها', 30.0700, -9.1500],
            ['Taliouine', 'Taliouine', 'تاليوين', 30.5320, -7.9160],
            ['Ouled Teima', 'Ouled Teima', 'أولاد تايمة', 30.3940, -9.2090],

            // ----- Guelmim – Oued Noun -------------------------------------
            ['Guelmim', 'Guelmim', 'كلميم', 28.9870, -10.0570],
            ['Tan-Tan', 'Tan-Tan', 'طانطان', 28.4370, -11.1030],
            ['Sidi Ifni', 'Sidi Ifni', 'سيدي إفني', 29.3790, -10.1720],
            ['Assa', 'Assa', 'أسا', 28.6090, -9.4270],

            // ----- Laâyoune – Sakia El Hamra -------------------------------
            ['Laâyoune', 'Laayoune', 'العيون', 27.1536, -13.2033],
            ['Boujdour', 'Boujdour', 'بوجدور', 26.1270, -14.4850],
            ['Smara', 'Smara', 'السمارة', 26.7390, -11.6720],
            ['Tarfaya', 'Tarfaya', 'طرفاية', 27.9390, -12.9220],

            // ----- Dakhla – Oued Ed-Dahab ----------------------------------
            ['Dakhla', 'Dakhla', 'الداخلة', 23.6848, -15.9580],
            ['Aousserd', 'Aousserd', 'أوسرد', 22.5600, -14.3300],
        ];
    }
}
