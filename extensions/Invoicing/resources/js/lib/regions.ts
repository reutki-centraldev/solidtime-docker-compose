/**
 * Country and currency options for selects, named in the language of the browser.
 */

// ISO 3166-1 alpha-2 codes (the server validates with league/iso3166)
const COUNTRY_CODES =
    'AD AE AF AG AI AL AM AO AQ AR AS AT AU AW AX AZ BA BB BD BE BF BG BH BI BJ BL BM BN BO BQ BR BS BT BV BW BY BZ CA CC CD CF CG CH CI CK CL CM CN CO CR CU CV CW CX CY CZ DE DJ DK DM DO DZ EC EE EG EH ER ES ET FI FJ FK FM FO FR GA GB GD GE GF GG GH GI GL GM GN GP GQ GR GS GT GU GW GY HK HM HN HR HT HU ID IE IL IM IN IO IQ IR IS IT JE JM JO JP KE KG KH KI KM KN KP KR KW KY KZ LA LB LC LI LK LR LS LT LU LV LY MA MC MD ME MF MG MH MK ML MM MN MO MP MQ MR MS MT MU MV MW MX MY MZ NA NC NE NF NG NI NL NO NP NR NU NZ OM PA PE PF PG PH PK PL PM PN PR PS PT PW PY QA RE RO RS RU RW SA SB SC SD SE SG SH SI SJ SK SL SM SN SO SR SS ST SV SX SY SZ TC TD TF TG TH TJ TK TL TM TN TO TR TT TV TW TZ UA UG UM US UY UZ VA VC VE VG VI VN VU WF WS YE YT ZA ZM ZW'.split(
        ' '
    );

const FALLBACK_CURRENCIES =
    'AED AUD BGN BRL CAD CHF CNY CZK DKK EUR GBP HKD HUF IDR ILS INR ISK JPY KRW MXN MYR NOK NZD PHP PLN RON RSD SEK SGD THB TRY UAH USD ZAR'.split(
        ' '
    );

export interface Option {
    value: string;
    label: string;
}

function displayNames(type: 'region' | 'currency'): Intl.DisplayNames | null {
    try {
        return new Intl.DisplayNames([navigator.language, 'en'], { type });
    } catch {
        return null;
    }
}

let countries: Option[] | null = null;
export function countryOptions(): Option[] {
    if (countries === null) {
        const names = displayNames('region');
        countries = COUNTRY_CODES.map((code) => ({
            value: code,
            label: names?.of(code) ?? code,
        })).sort((a, b) => a.label.localeCompare(b.label));
    }
    return countries;
}

let currencies: Option[] | null = null;
export function currencyOptions(): Option[] {
    if (currencies === null) {
        const names = displayNames('currency');
        let codes = FALLBACK_CURRENCIES;
        const intl = Intl as unknown as { supportedValuesOf?: (key: string) => string[] };
        if (typeof intl.supportedValuesOf === 'function') {
            try {
                codes = intl.supportedValuesOf('currency');
            } catch {
                // Keep the fallback list
            }
        }
        currencies = codes.map((code) => ({
            value: code,
            label: `${code} – ${names?.of(code) ?? code}`,
        }));
    }
    return currencies;
}
