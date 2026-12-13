(() => {
    const questCards = [...document.querySelectorAll('[data-learner-daily-quest][data-ready="1"]')];

    function matchingCards(source) {
        return questCards.filter((card) =>
            card.dataset.questDate === source.dataset.questDate
            && card.dataset.questKey === source.dataset.questKey
        );
    }

    function showFeedback(card, message, tone = '') {
        const feedback = card.querySelector('[data-quest-feedback]');
        if (!feedback) return;
        feedback.textContent = message;
        feedback.classList.toggle('is-error', tone === 'error');
        feedback.classList.toggle('is-success', tone === 'success');
    }

    function updateClassroomRankings(streakDays) {
        document.querySelectorAll('.learner-streak-rank-list').forEach((list) => {
            const rows = [...list.querySelectorAll('.learner-streak-rank-row')];
            rows.forEach((row) => {
                if (!row.classList.contains('is-you')) return;
                const count = row.querySelector('.learner-streak-rank-days b');
                const unit = row.querySelector('.learner-streak-rank-days small');
                if (count) count.textContent = String(streakDays);
                if (unit) unit.textContent = streakDays === 1 ? 'day' : 'days';
            });
            rows.sort((left, right) => {
                const leftDays = Number(left.querySelector('.learner-streak-rank-days b')?.textContent || 0);
                const rightDays = Number(right.querySelector('.learner-streak-rank-days b')?.textContent || 0);
                if (leftDays !== rightDays) return rightDays - leftDays;
                const leftName = left.querySelector('.learner-streak-rank-name b')?.textContent || '';
                const rightName = right.querySelector('.learner-streak-rank-name b')?.textContent || '';
                return leftName.localeCompare(rightName, undefined, { sensitivity: 'base' });
            });

            let rank = 0;
            let previousDays = null;
            rows.forEach((row, index) => {
                const days = Number(row.querySelector('.learner-streak-rank-days b')?.textContent || 0);
                if (previousDays === null || days !== previousDays) rank = index + 1;
                const rankNumber = row.querySelector('.learner-streak-rank-number');
                if (rankNumber) {
                    rankNumber.textContent = String(rank);
                    rankNumber.setAttribute('aria-label', `Rank ${rank}`);
                }
                list.appendChild(row);
                previousDays = days;
            });
        });
    }

    function showCompletion(source, result) {
        const cards = matchingCards(source);
        const previousStampCount = Number(source.querySelector('[data-quest-stamp-count]')?.textContent || 0);
        if (result.streak_available && Number.isFinite(Number(result.streak_days))) {
            updateClassroomRankings(Number(result.streak_days));
            document.querySelectorAll('[data-learner-streak-count]').forEach((counter) => {
                const days = Number(result.streak_days);
                counter.textContent = counter.dataset.countFormat === 'days'
                    ? `${days} ${days === 1 ? 'day' : 'days'}`
                    : String(days);
                const unit = counter.parentElement?.querySelector('[data-learner-streak-unit]');
                if (unit) unit.textContent = days === 1 ? 'day' : 'days';
            });
        }
        cards.forEach((card) => {
            const play = card.querySelector('[data-quest-play]');
            const completed = card.querySelector('[data-quest-complete]');
            const count = card.querySelector('[data-quest-stamp-count]');
            const recoveryNote = card.querySelector('[data-quest-recovery-note]');
            const sceneCaption = card.querySelector('.learner-daily-quest-scene-caption');
            const collection = card.querySelector('[data-quest-collection]');
            card.classList.add('is-complete');
            if (play) play.hidden = true;
            if (sceneCaption) sceneCaption.textContent = result.reveal || card.dataset.reveal || sceneCaption.textContent;
            if (completed) {
                completed.hidden = false;
                const detail = completed.querySelector('p');
                if (detail) {
                    const explanation = result.explanation || card.dataset.explanation || '';
                    const reveal = result.reveal || card.dataset.reveal || '';
                    detail.textContent = [explanation, reveal].filter(Boolean).join(' ');
                }
            }
            if (count && Number.isFinite(Number(result.stamp_count))) {
                count.textContent = String(result.stamp_count);
            }
            if (collection && result.collection) {
                const collectionTitle = collection.querySelector('[data-quest-collection-title]');
                const collectionProgress = collection.querySelector('[data-quest-collection-progress]');
                const pageCount = Number(result.collection.page_count) || 0;
                const progress = Number(result.collection.progress) || 0;
                const justUnlocked = Number(result.stamp_count) > previousStampCount
                    && Number(result.stamp_count) % 3 === 0;
                collection.classList.toggle('is-unlocked', Boolean(result.collection.unlocked));
                if (collectionTitle) {
                    collectionTitle.textContent = result.collection.unlocked
                        ? `${justUnlocked ? 'Scene unlocked' : 'In your album'}: ${result.collection.reward_name}`
                        : 'Collect 3 stamps to reveal a scene';
                }
                if (collectionProgress) {
                    collectionProgress.textContent = `${progress} of 3 stamps toward your next scene · ${pageCount} ${pageCount === 1 ? 'scene' : 'scenes'} collected`;
                }
            }
            if (recoveryNote) recoveryNote.hidden = true;
            showFeedback(card, result.message || 'Today’s stamp is saved.', 'success');
        });
    }

    async function sendAction(card, action, choice = '') {
        const controls = [...card.querySelectorAll('[data-quest-answer], [data-quest-solution]')];
        const requestController = new AbortController();
        const requestTimeout = window.setTimeout(() => requestController.abort(), 20000);
        controls.forEach((control) => { control.disabled = true; });
        showFeedback(card, 'Saving your answer…');

        try {
            const body = new URLSearchParams({
                _tab: card.dataset.tab,
                _csrf: card.dataset.csrf,
                quest_action: action,
            });
            if (choice !== '') body.set('choice', choice);

            const response = await fetch(card.dataset.endpoint, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8',
                },
                body,
                signal: requestController.signal,
            });
            if (response.redirected) {
                throw new Error('Your sign-in expired. Refresh the page and sign in again.');
            }
            const result = await response.json().catch(() => ({
                error: `The quest server returned an unreadable response (HTTP ${response.status}). Refresh the page and try again.`,
            }));
            if (!response.ok) throw new Error(result.error || 'Your answer could not be saved. Please try again.');

            if (result.completed) {
                showCompletion(card, result);
            } else {
                showFeedback(card, [result.message, result.hint].filter(Boolean).join(' '), 'error');
            }
        } catch (error) {
            const message = error instanceof Error && error.name === 'AbortError'
                ? 'The request is taking too long. Check your connection and try again.'
                : error instanceof Error
                    ? error.message
                    : 'Your answer could not be saved. Please try again.';
            showFeedback(card, message, 'error');
        } finally {
            window.clearTimeout(requestTimeout);
            const isCompleted = card.querySelector('[data-quest-complete]')?.hidden === false;
            if (!isCompleted) controls.forEach((control) => { control.disabled = false; });
        }
    }

    questCards.forEach((card) => {
        card.querySelectorAll('[data-quest-answer]').forEach((button) => {
            button.addEventListener('click', () => sendAction(card, 'answer', button.dataset.questAnswer));
        });
        card.querySelector('[data-quest-solution]')?.addEventListener('click', () => sendAction(card, 'show_solution'));
    });
})();
