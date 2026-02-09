export function buildRegex(pattern, { anchored = false, flags = 'i' } = {}) {
    const body = buildRegexBody(pattern);
    if (body === null) return null;
    const source = anchored ? `^${body}$` : body;
    return new RegExp(source, flags);
}

export function buildRegexBody(pattern) {
    const tokens = parsePattern(pattern);
    if (!tokens) return null;
    return tokens.map(tokenToRegex).join('');
}

export function generateCode(pattern) {
    const tokens = parsePattern(pattern);
    if (!tokens) return '';
    let code = '';
    for (const token of tokens) {
        for (let i = 0; i < token.repeat; i++) {
            if (token.type === 'class') {
                const idx = Math.floor(Math.random() * token.chars.length);
                code += token.chars[idx];
            } else {
                code += token.literal;
            }
        }
    }
    return code;
}

function parsePattern(pattern) {
    const tokens = [];
    const length = pattern.length;
    let i = 0;

    while (i < length) {
        const ch = pattern[i];
        let token = null;

        if (ch === '[') {
            const end = pattern.indexOf(']', i + 1);
            if (end === -1) return null;
            const content = pattern.slice(i + 1, end);
            const chars = expandClass(content);
            if (!chars.length) return null;
            token = { type: 'class', chars };
            i = end + 1;
        } else if (ch === '\\') {
            if (i + 1 >= length) return null;
            token = { type: 'literal', literal: pattern[i + 1] };
            i += 2;
        } else if (ch === '{' || ch === '}') {
            return null;
        } else {
            token = { type: 'literal', literal: ch };
            i += 1;
        }

        let repeat = 1;
        if (i < length && pattern[i] === '{') {
            const end = pattern.indexOf('}', i + 1);
            if (end === -1) return null;
            const num = pattern.slice(i + 1, end);
            if (num === '' || !/^\d+$/.test(num)) return null;
            repeat = Number.parseInt(num, 10);
            if (repeat < 1) return null;
            i = end + 1;
        }

        token.repeat = repeat;
        tokens.push(token);
    }

    return tokens.length ? tokens : null;
}

function expandClass(content) {
    const chars = [];
    for (let i = 0; i < content.length; i++) {
        const ch = content[i];
        if (ch === '\\' && i + 1 < content.length) {
            chars.push(content[i + 1]);
            i += 1;
            continue;
        }
        if (i + 2 < content.length && content[i + 1] === '-') {
            const start = content.charCodeAt(i);
            const end = content.charCodeAt(i + 2);
            if (start > end) return [];
            for (let code = start; code <= end; code++) {
                chars.push(String.fromCharCode(code));
            }
            i += 2;
            continue;
        }
        chars.push(ch);
    }

    return Array.from(new Set(chars));
}

function tokenToRegex(token) {
    if (token.type === 'class') {
        const escaped = token.chars.map(escapeClassChar).join('');
        const base = `[${escaped}]`;
        return token.repeat > 1 ? `${base}{${token.repeat}}` : base;
    }

    const literal = escapeRegex(token.literal);
    return token.repeat > 1 ? `(?:${literal}){${token.repeat}}` : literal;
}

function escapeRegex(value) {
    return value.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
}

function escapeClassChar(value) {
    return /[\\\]-]/.test(value) ? `\\${value}` : value;
}
