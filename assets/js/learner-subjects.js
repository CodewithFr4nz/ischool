(() => {
    const library = document.querySelector('[data-learner-subjects]');
    if (!library) return;

    const cards = Array.from(library.querySelectorAll('[data-subject-card]'));
    const filters = Array.from(library.querySelectorAll('[data-subject-filter]'));
    const filterStatus = library.querySelector('[data-subject-filter-status]');
    const noMatches = library.querySelector('[data-subject-no-matches]');
    const learnerId = library.dataset.learnerId;
    const storageKey = `ischool.learner.subjects.saved.v1.${learnerId}`;
    let savedSubjectIds = new Set();

    try {
        const storedIds = JSON.parse(window.localStorage.getItem(storageKey) || '[]');
        if (Array.isArray(storedIds)) {
            savedSubjectIds = new Set(storedIds.filter((id) => /^\d+$/.test(String(id))));
        }
    } catch (error) {
        // The filters and current-page bookmark state still work when storage is unavailable.
    }

    const updateBookmark = (button) => {
        const isSaved = savedSubjectIds.has(button.dataset.subjectId);
        const subjectName = button.dataset.subjectName || 'subject';
        button.classList.toggle('is-saved', isSaved);
        button.setAttribute('aria-pressed', String(isSaved));
        button.setAttribute('aria-label', `${isSaved ? 'Remove' : 'Save'} ${subjectName} ${isSaved ? 'from' : 'to'} saved subjects`);
    };

    library.querySelectorAll('[data-subject-bookmark]').forEach((button) => {
        updateBookmark(button);
        button.addEventListener('click', () => {
            const subjectId = button.dataset.subjectId;
            if (!subjectId) return;
            if (savedSubjectIds.has(subjectId)) savedSubjectIds.delete(subjectId);
            else savedSubjectIds.add(subjectId);
            updateBookmark(button);
            try {
                window.localStorage.setItem(storageKey, JSON.stringify(Array.from(savedSubjectIds)));
            } catch (error) {
                // Keep the current-page state even if the browser blocks local storage.
            }
        });
    });

    filters.forEach((filter) => {
        filter.addEventListener('click', () => {
            const selectedCategory = filter.dataset.subjectFilter || 'all';
            let visibleCount = 0;

            filters.forEach((item) => {
                const isActive = item === filter;
                item.classList.toggle('is-active', isActive);
                item.setAttribute('aria-pressed', String(isActive));
            });

            cards.forEach((card) => {
                const isVisible = selectedCategory === 'all' || card.dataset.subjectCategory === selectedCategory;
                card.hidden = !isVisible;
                if (isVisible) visibleCount += 1;
            });

            if (filterStatus) {
                filterStatus.textContent = `${visibleCount} ${visibleCount === 1 ? 'subject' : 'subjects'}`;
            }
            if (noMatches) noMatches.hidden = visibleCount > 0;
        });
    });
})();
