/**
 * Currency Switcher JS
 * Converts prices from any source currency to the user's selected currency
 */
const CurrencySwitcher = {
    currentCurrency: (() => {
        const m = document.cookie.match(/(?:^|;\s*)currency=([^;]+)/);
        if (m) return decodeURIComponent(m[1]);
        const ls = localStorage.getItem('currency');
        if (ls) return ls;
        const lang = (document.documentElement.lang || '').slice(0, 2);
        return lang === 'id' ? 'IDR' : 'IDR';
    })(),
    rates: null,

    currencies: {
        IDR: { symbol: 'Rp', decimals: 0, position: 'before' },
        SGD: { symbol: 'S$', decimals: 2, position: 'before' },
        USD: { symbol: '$', decimals: 2, position: 'before' }
    },

    async init() {
        await this.fetchRates();
        this.render();
        this.bindEvents();
    },

    async fetchRates() {
        const cacheTime = parseInt(localStorage.getItem('currency_rates_time') || '0');
        const now = Date.now();
        if (this.rates && (now - cacheTime) < 1800000) return;

        try {
            const baseUrl = document.querySelector('meta[name="base-url"]')?.content || '';
            const resp = await fetch(baseUrl + '/ajax/currency-rates.php');
            const json = await resp.json();
            if (json.success) {
                this.rates = json.rates;
                localStorage.setItem('currency_rates', JSON.stringify(this.rates));
                localStorage.setItem('currency_rates_time', now);
            } else {
                throw new Error(json.error);
            }
        } catch (e) {
            const cached = localStorage.getItem('currency_rates');
            if (cached) {
                this.rates = JSON.parse(cached);
            } else {
                this.rates = { IDR: 20566, SGD: 1.48, USD: 1.09 };
            }
        }
    },

    /**
     * Convert amount from one currency to another using EUR as pivot
     */
    convert(amount, fromCurrency, toCurrency) {
        if (fromCurrency === toCurrency || !this.rates) return amount;
        const eurAmount = amount / (this.rates[fromCurrency] || 1);
        return eurAmount * (this.rates[toCurrency] || 1);
    },

    format(amount, currency) {
        const cfg = this.currencies[currency] || this.currencies.IDR;
        const formatted = new Intl.NumberFormat(window.I18N ? window.I18N.locale : 'id-ID', {
            minimumFractionDigits: cfg.decimals,
            maximumFractionDigits: cfg.decimals
        }).format(amount);
        return cfg.position === 'before'
            ? cfg.symbol + ' ' + formatted
            : formatted + ' ' + cfg.symbol;
    },

    render() {
        document.querySelectorAll('.currency-price').forEach(el => {
            const price = parseFloat(el.dataset.price);
            const fromCurrency = el.dataset.fromCurrency || 'IDR';
            if (!isNaN(price)) {
                const converted = this.convert(price, fromCurrency, this.currentCurrency);
                var _txt = this.format(converted, this.currentCurrency);
                var _sym = (this.currencies[this.currentCurrency] || {}).symbol || '';
                if (_sym && _txt.indexOf(_sym + _sym) === 0) _txt = _txt.slice(_sym.length);
                el.textContent = _txt;
            }
        });
        document.querySelectorAll('.currency-btn').forEach(btn => {
            btn.classList.toggle('active', btn.dataset.currency === this.currentCurrency);
        });
        var labelEl = document.getElementById('currencyLabel');
        if (labelEl) labelEl.textContent = this.currentCurrency;
        document.querySelectorAll('[data-currency-symbol]').forEach(function (el) {
            var cfg0 = CurrencySwitcher.currencies[CurrencySwitcher.currentCurrency] || CurrencySwitcher.currencies.IDR;
            el.textContent = '(' + cfg0.symbol + ')';
        });
        document.querySelectorAll('[data-currency-code]').forEach(function (el) {
            el.textContent = CurrencySwitcher.currentCurrency;
        });
        try {
            document.dispatchEvent(new CustomEvent('currency:changed', { detail: { currency: this.currentCurrency } }));
        } catch (e) {}
    },

    switchTo(currency) {
        if (this.currencies[currency]) {
            var prev = this.currentCurrency;
            this.currentCurrency = currency;
            try { localStorage.setItem('currency', currency); } catch (e) {}
            document.cookie = 'currency=' + encodeURIComponent(currency) + '; path=/; max-age=31536000; SameSite=Lax';
            this.render();
            if (currency !== prev && window.location && window.location.pathname) {
                try { sessionStorage.setItem('currencyApplied:' + currency + ':' + window.location.pathname, '1'); } catch (e) {}
                window.location.reload();
            }
        }
    },

    bindEvents() {
        document.querySelectorAll('.currency-btn').forEach(btn => {
            btn.addEventListener('click', (e) => {
                e.preventDefault();
                this.switchTo(btn.dataset.currency);
            });
        });
    }
};

window.CurrencySwitcher = CurrencySwitcher;

document.addEventListener('DOMContentLoaded', () => CurrencySwitcher.init());
