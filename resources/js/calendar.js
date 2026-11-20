let calendarLocaleCache;

export function calendarLocale() {
    if (calendarLocaleCache !== undefined) {
        return calendarLocaleCache;
    }

    const locale = document.documentElement.lang;

    if (!locale) {
        calendarLocaleCache = undefined;

        return undefined;
    }

    const names = (options, count, dateAt) => Array.from({ length: count }, (_, index) => new Intl.DateTimeFormat(locale, {
        ...options,
        timeZone: 'UTC',
    }).format(dateAt(index)));
    let firstDay = 1;

    try {
        const week = new Intl.Locale(locale).weekInfo;

        if (week && Number.isInteger(week.firstDay)) {
            firstDay = week.firstDay === 7 ? 0 : week.firstDay;
        }
    } catch (error) {
        firstDay = 1;
    }

    calendarLocaleCache = {
        firstDayOfWeek: firstDay,
        weekdays: {
            shorthand: names({ weekday: 'short' }, 7, (index) => new Date(Date.UTC(2020, 5, 7 + index))),
            longhand: names({ weekday: 'long' }, 7, (index) => new Date(Date.UTC(2020, 5, 7 + index))),
        },
        months: {
            shorthand: names({ month: 'short' }, 12, (index) => new Date(Date.UTC(2020, index, 15))),
            longhand: names({ month: 'long' }, 12, (index) => new Date(Date.UTC(2020, index, 15))),
        },
        time_24hr: true,
    };

    return calendarLocaleCache;
}

export function calendarAltFormat(withTime) {
    const sample = new Intl.DateTimeFormat(document.documentElement.lang || undefined, {
        day: '2-digit',
        month: '2-digit',
        year: 'numeric',
        timeZone: 'UTC',
    }).format(new Date(Date.UTC(2001, 1, 3)));
    const date = sample.replace('2001', 'Y').replace('02', 'm').replace('03', 'd');

    return withTime ? `${date} H:i` : date;
}
