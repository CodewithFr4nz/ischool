(() => {
    const directoryNode = document.getElementById('signup-school-directory-data');
    const districtSelect = document.getElementById('signup-school-district');
    const schoolSelect = document.getElementById('signup-school-select');
    if (!directoryNode || !districtSelect || !schoolSelect) return;

    let schools = [];
    try {
        schools = JSON.parse(directoryNode.textContent || '[]');
    } catch {
        schoolSelect.replaceChildren(new Option('School directory could not be loaded', ''));
        return;
    }

    const initiallySelectedSchool = schoolSelect.dataset.selectedSchool || '';
    const renderSchools = (preferredSchoolId = '') => {
        const district = districtSelect.value;
        schoolSelect.replaceChildren();

        if (!district) {
            schoolSelect.add(new Option('Choose your district first', ''));
            schoolSelect.disabled = true;
            return;
        }

        const districtSchools = schools
            .filter((school) => school.district === district)
            .sort((first, second) => first.school_name.localeCompare(second.school_name));
        schoolSelect.add(new Option(districtSchools.length ? 'Choose your school' : 'No public schools listed for this district', ''));

        districtSchools.forEach((school) => {
            schoolSelect.add(new Option(`${school.school_name} · School ID ${school.school_id}`, school.school_id));
        });

        schoolSelect.disabled = districtSchools.length === 0;
        if (preferredSchoolId && districtSchools.some((school) => school.school_id === preferredSchoolId)) {
            schoolSelect.value = preferredSchoolId;
        }
    };

    districtSelect.addEventListener('change', () => renderSchools());
    renderSchools(initiallySelectedSchool);
})();
