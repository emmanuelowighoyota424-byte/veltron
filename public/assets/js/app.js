(() => {
  'use strict';
  const financeType = document.querySelector('#finance-type');
  const financeCategory = document.querySelector('#finance-category');
  if (financeType && financeCategory) {
    const categories = {
      income: ['Salary', 'Business', 'Freelance', 'Investment', 'Gift', 'Other'],
      expense: ['Food', 'Transport', 'Housing', 'Utilities', 'Shopping', 'Health', 'Education', 'Business', 'Other']
    };
    const refreshCategories = () => {
      const previous = financeCategory.value;
      financeCategory.replaceChildren(...categories[financeType.value].map((name) => {
        const option = document.createElement('option');
        option.value = name;
        option.textContent = name;
        return option;
      }));
      if (categories[financeType.value].includes(previous)) financeCategory.value = previous;
    };
    financeType.addEventListener('change', refreshCategories);
    refreshCategories();
  }
  const toggle = document.querySelector('.menu-toggle');
  const nav = document.querySelector('.nav-links');
  if (!toggle || !nav) return;
  toggle.addEventListener('click', () => {
    const expanded = toggle.getAttribute('aria-expanded') === 'true';
    toggle.setAttribute('aria-expanded', String(!expanded));
    nav.classList.toggle('is-open', !expanded);
    document.body.classList.toggle('menu-open', !expanded);
  });
  nav.querySelectorAll('a').forEach((link) => link.addEventListener('click', () => {
    toggle.setAttribute('aria-expanded', 'false');
    nav.classList.remove('is-open');
    document.body.classList.remove('menu-open');
  }));
})();
