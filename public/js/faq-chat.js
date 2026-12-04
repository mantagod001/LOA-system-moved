(function () {
    var dataNode = document.getElementById('faq-chat-data');
    var panel = document.getElementById('faq-chat');
    var toggle = document.getElementById('faq-chat-toggle');
    var log = document.getElementById('faq-chat-log');
    var list = document.getElementById('faq-chat-list');
    var form = document.getElementById('faq-chat-form');
    var input = document.getElementById('faq-chat-input');

    if (!dataNode || !panel || !toggle || !log || !list || !form || !input) {
        return;
    }

    var entries = JSON.parse(dataNode.textContent || '[]');

    function escapeText(value) {
        return String(value)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;');
    }

    function addMessage(text, fromUser) {
        var item = document.createElement('p');
        item.className = fromUser
            ? 'ml-8 rounded-xl bg-maroon-800 px-3 py-2 text-cream-50'
            : 'mr-6 rounded-xl bg-cream-100 px-3 py-2 leading-relaxed text-maroon-900';
        item.innerHTML = escapeText(text);
        log.appendChild(item);
        log.scrollTop = log.scrollHeight;
    }

    function reply(entry) {
        addMessage(entry.question, true);
        addMessage(entry.answer, false);
    }

    var stopWords = {
        a: true, an: true, and: true, are: true, can: true, do: true, does: true,
        for: true, get: true, how: true, i: true, if: true, in: true, is: true,
        it: true, my: true, not: true, of: true, on: true, or: true, the: true,
        to: true, what: true, when: true, where: true, which: true, who: true,
        why: true, will: true, with: true
    };

    function escapeRegex(value) {
        return value.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
    }

    function match(text) {
        var query = text.toLowerCase();
        var best = null;
        var bestScore = 0;

        entries.forEach(function (entry) {
            var score = 0;
            (entry.keywords || []).forEach(function (keyword) {
                var pattern = new RegExp('(^|[^a-z0-9])' + escapeRegex(keyword.toLowerCase()) + '([^a-z0-9]|$)');
                if (pattern.test(query)) {
                    score += keyword.length * 2;
                }
            });

            // Also check meaningful words in the question text as a secondary signal
            (entry.question || '').toLowerCase().split(/[^a-z0-9]+/).forEach(function (word) {
                if (word.length < 3 || stopWords[word]) {
                    return;
                }
                var pattern = new RegExp('(^|[^a-z0-9])' + escapeRegex(word) + '([^a-z0-9]|$)');
                if (pattern.test(query)) {
                    score += word.length;
                }
            });

            if (score > bestScore) {
                best = entry;
                bestScore = score;
            }
        });

        return bestScore > 0 ? best : null;
    }

    var groups = [];
    entries.forEach(function (entry, index) {
        var group = null;
        groups.forEach(function (item) {
            if (item.name === entry.group) {
                group = item;
            }
        });
        if (!group) {
            group = { name: entry.group || 'Questions', options: [] };
            groups.push(group);
        }
        group.options.push({ index: index, question: entry.question });
    });

    groups.forEach(function (group) {
        var section = document.createElement('optgroup');
        section.label = group.name;
        group.options.forEach(function (option) {
            var item = document.createElement('option');
            item.value = String(option.index);
            item.textContent = option.question;
            section.appendChild(item);
        });
        list.appendChild(section);
    });

    list.addEventListener('change', function () {
        if (list.value === '') {
            return;
        }
        reply(entries[Number(list.value)]);
        list.value = '';
    });

    addMessage('Choose a question from the list, or type your own.', false);

    toggle.addEventListener('click', function () {
        var open = panel.classList.toggle('hidden') === false;
        toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        toggle.textContent = open ? 'Close help' : 'Ask about LOA';
        if (open) {
            input.focus();
        }
    });

    form.addEventListener('submit', function (event) {
        event.preventDefault();
        var text = input.value.trim();
        if (!text) {
            return;
        }
        input.value = '';
        var entry = match(text);
        if (!entry) {
            addMessage(text, true);
            addMessage('Choose a question from the list, or ask about requesting an LOA, duration limits (1–12 months), extending or returning early, checking status, Certificate of Return, or resubmitting.', false);
            return;
        }
        addMessage(text, true);
        addMessage(entry.answer, false);
    });
})();
