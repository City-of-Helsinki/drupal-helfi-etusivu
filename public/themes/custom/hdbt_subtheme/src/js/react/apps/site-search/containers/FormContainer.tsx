import { Accordion, AccordionSize, Button, ButtonVariant, Checkbox, Search } from 'hds-react';
import { useAtom, useAtomValue, useSetAtom } from 'jotai';
import { type Ref, type SyntheticEvent, useCallback, useEffect, useId, useLayoutEffect, useRef, useState } from 'react';
import { createPortal } from 'react-dom';
import { defaultCheckboxStyle } from '@/react/common/constants/checkboxStyle';
import useSearchSuggestions from '../hooks/useSearchSuggestions';
import { FILTERS_CLOSE_BUTTON_CLASS } from '../hooks/useSelectionFocus';
import {
  queryResetCountAtom,
  stagedBundlesAtom,
  stagedQueryAtom,
  submitAllSearchAtom,
  submitNewsSearchAtom,
} from '../store';

type FormContainerProps = {
  withBundleFilters?: boolean;
  filtersRef?: Ref<HTMLDivElement>;
};

const BUNDLE_OPTIONS = [
  {
    value: 'news',
    label: Drupal.t('News', {}, { context: 'Site search' }),
  },
  { value: 'contacts', label: Drupal.t('Contacts', {}, { context: 'Site search' }) },
  {
    value: 'others',
    label: Drupal.t('Other content', {}, { context: 'Site search' }),
  },
];

const FormContainer = ({ withBundleFilters = false, filtersRef }: FormContainerProps) => {
  const [inputValue, setInputValue] = useAtom(stagedQueryAtom);
  const [stagedBundles, setStagedBundles] = useAtom(stagedBundlesAtom);
  const queryResetCount = useAtomValue(queryResetCountAtom);
  const submitAll = useSetAtom(submitAllSearchAtom);
  const submitNews = useSetAtom(submitNewsSearchAtom);

  const lang = drupalSettings?.path?.currentLanguage ?? 'fi';
  const aiRegisterUrl = drupalSettings?.helfi_site_search?.ai_register_url;

  const { data: suggestions } = useSearchSuggestions(lang);
  const [suggestionsOpen, setSuggestionsOpen] = useState(false);
  const inputWrapperRef = useRef<HTMLDivElement>(null);
  const inputElRef = useRef<HTMLInputElement | null>(null);
  const [suggestionsAnchor, setSuggestionsAnchor] = useState<HTMLElement | null>(null);
  const suggestionsId = useId();
  const listVisible = suggestionsOpen && !!suggestions?.length;
  // Index of the option highlighted with the arrow keys. DOM focus stays in
  // the input so the focused option is exposed via aria-activedescendant.
  const [activeIndex, setActiveIndex] = useState(-1);
  const activeOptionId = listVisible && activeIndex >= 0 ? `${suggestionsId}-option-${activeIndex}` : null;

  // Keeps the latest input value available to the focus listener below,
  // which is set up only once and would otherwise always see the value
  // from when it was attached.
  const inputValueRef = useRef(inputValue);
  useEffect(() => {
    inputValueRef.current = inputValue;
  }, [inputValue]);

  // Search hides its real <input>, so we grab it once it's rendered. Its
  // parent element positions the suggestions list and also contains the
  // input itself, so it doubles as the "are we still inside this feature"
  // boundary for closing suggestions on blur.
  useLayoutEffect(() => {
    const input = inputWrapperRef.current?.querySelector<HTMLInputElement>('input[type="search"]');
    const anchor = input?.parentElement ?? null;
    if (anchor) {
      anchor.style.position = 'relative';
    }
    setSuggestionsAnchor(anchor);

    if (!input || !anchor) return;

    inputElRef.current = input;
    // Search renders the input as a plain searchbox when its own suggestions
    // are not used, and it never re-renders these props, so they stick.
    // aria-expanded is only valid on the input once it is a combobox.
    input.setAttribute('role', 'combobox');
    input.setAttribute('aria-autocomplete', 'none');
    input.setAttribute('aria-controls', suggestionsId);
    input.setAttribute('aria-expanded', 'false');

    const handleFocus = () => {
      // Suggestions only make sense for an empty input, whether that's on
      // focus, after clearing, or after typing something and deleting it.
      if (inputValueRef.current === '') {
        setSuggestionsOpen(true);
      }
    };
    input.addEventListener('focus', handleFocus);

    // Close once focus leaves both the input and the suggestions list
    // (portaled into anchor), not just when it leaves the whole form.
    const handleFocusOut = () => {
      setTimeout(() => {
        if (!anchor.contains(document.activeElement)) {
          setSuggestionsOpen(false);
        }
      }, 10);
    };
    anchor.addEventListener('focusout', handleFocusOut);

    return () => {
      input.removeEventListener('focus', handleFocus);
      anchor.removeEventListener('focusout', handleFocusOut);
    };
  }, [queryResetCount]);

  // Start from no highlighted option every time the list opens.
  useEffect(() => {
    if (!listVisible) setActiveIndex(-1);
  }, [listVisible]);

  // Reflect open/closed state and the highlighted option to assistive tech.
  // A layout effect, so aria-activedescendant changes in the same frame as the
  // highlight.
  useLayoutEffect(() => {
    const input = inputElRef.current;
    if (!input) return;

    input.setAttribute('aria-expanded', listVisible ? 'true' : 'false');

    if (activeOptionId) {
      input.setAttribute('aria-activedescendant', activeOptionId);
      document.getElementById(activeOptionId)?.scrollIntoView({ block: 'nearest' });
    } else {
      input.removeAttribute('aria-activedescendant');
    }
  }, [listVisible, activeOptionId]);

  const toggleBundle = (value: string, checked: boolean) =>
    setStagedBundles(checked ? [...stagedBundles, value] : stagedBundles.filter((b) => b !== value));

  const handleChange = useCallback(
    (e: React.ChangeEvent<HTMLInputElement>) => {
      if (!e.target.value && !e.nativeEvent) return;
      setInputValue(e.target.value);
      // Not autocomplete: typing closes the suggestions, clearing the
      // input back to empty (or focusing an empty one) shows them again.
      setSuggestionsOpen(e.target.value === '');
    },
    [setInputValue],
  );

  const handleSend = useCallback(() => {
    setSuggestionsOpen(false);
    withBundleFilters ? submitAll() : submitNews();
  }, [withBundleFilters, submitAll, submitNews]);

  const selectSuggestion = useCallback(
    (term: string) => {
      setInputValue(term);
      handleSend();
    },
    [setInputValue, handleSend],
  );

  const onSubmit = (event: SyntheticEvent<HTMLFormElement>) => {
    event.preventDefault();
    handleSend();
  };

  const handleKeyDown = useCallback(
    (event: React.KeyboardEvent<HTMLFormElement>) => {
      if (event.key === 'Escape' && suggestionsOpen) {
        setSuggestionsOpen(false);
        event.stopPropagation();
        return;
      }

      const isSearchField = (event.target as HTMLElement | null)?.getAttribute('type') === 'search';

      // Arrow keys move the highlight through the options or
      // open the list if it's closed and the input is empty.
      if (isSearchField && (event.key === 'ArrowDown' || event.key === 'ArrowUp')) {
        event.preventDefault();
        if (!listVisible) {
          if (inputValue === '') setSuggestionsOpen(true);
          return;
        }
        const count = suggestions?.length ?? 0;
        const down = event.key === 'ArrowDown';
        setActiveIndex((index) => {
          if (down) return (index + 1) % count;
          return index <= 0 ? count - 1 : index - 1;
        });
        return;
      }

      // Enter picks the highlighted option.
      const activeSuggestion = activeOptionId ? suggestions?.[activeIndex] : undefined;
      if (event.key === 'Enter' && isSearchField && activeSuggestion) {
        event.preventDefault();
        selectSuggestion(activeSuggestion.term);
        return;
      }

      if (event.key !== 'Enter' || !isSearchField || inputValue.trim()) {
        return;
      }

      event.preventDefault();
      handleSend();
    },
    [inputValue, handleSend, suggestionsOpen, listVisible, suggestions, activeIndex, activeOptionId, selectSuggestion],
  );

  const [searchInputProps] = useState({
    className: 'hdbt-search--react__input hdbt-search__search-input',
    texts: {
      language: lang,
      label: Drupal.t('Search term or question', {}, { context: 'Site search' }),
      searchPlaceholder: undefined,
    },
  });

  return (
    <search aria-label={Drupal.t('Site search', {}, { context: 'Site search section aria-label' })}>
      <form
        className='hdbt-search--react__form-container hdbt-search--react__form-container--site-search'
        onSubmit={onSubmit}
        onKeyDown={handleKeyDown}
      >
        <div className='hdbt-search--react__input-wrapper' ref={inputWrapperRef}>
          <Search
            key={queryResetCount}
            {...searchInputProps}
            onChange={handleChange}
            onSend={handleSend}
            value={inputValue}
          />
        </div>
        {suggestionsAnchor &&
          listVisible &&
          suggestions &&
          createPortal(
            <div
              id={suggestionsId}
              className='hdbt-search-suggestions'
              role='listbox'
              aria-label={Drupal.t('Search suggestions', {}, { context: 'Site search' })}
              onMouseDown={(e) => {
                // Focus stays in the input even when the list is clicked.
                e.preventDefault();
                // Clicking blank space in the list (not an option, not the
                // scrollbar) closes it, so it doesn't stay open over whatever
                // is behind it.
                const target = e.target as HTMLElement;
                const clickedScrollbar = target === e.currentTarget && e.nativeEvent.offsetX >= target.clientWidth;
                if (!clickedScrollbar && !target.closest('[role="option"]')) {
                  setSuggestionsOpen(false);
                }
              }}
            >
              {suggestions.map(({ id, term }, index) => (
                // biome-ignore lint/a11y/useKeyWithClickEvents: keyboard selection happens on the combobox input
                <div
                  key={id}
                  id={`${suggestionsId}-option-${index}`}
                  role='option'
                  // Not in the tab order: the input keeps focus and points
                  // at the highlighted option with aria-activedescendant.
                  tabIndex={-1}
                  // Nothing is selected until Enter or a click.
                  aria-selected='false'
                  className={`hdbt-search-suggestions__option${index === activeIndex ? ' hdbt-search-suggestions__option--active' : ''}`}
                  onClick={() => selectSuggestion(term)}
                >
                  {term}
                </div>
              ))}
            </div>,
            suggestionsAnchor,
          )}
        {withBundleFilters && (
          <div
            className='hdbt-search--react__filters-container hdbt-search--react__filters-container--site-search'
            ref={filtersRef}
          >
            <Accordion
              border
              card
              className='hdbt-search--react__filters hdbt-search--react__filters--site-search'
              closeButtonClassName={FILTERS_CLOSE_BUTTON_CLASS}
              heading={Drupal.t('Filter search results', {}, { context: 'Site search' })}
              headingLevel={2}
              initiallyOpen={false}
              language={lang}
              size={AccordionSize.Small}
              theme={{
                '--padding-horizontal': 'var(--spacing-s)',
                '--header-outline-color-focus': 'var(--color-black-90)',
              }}
            >
              <fieldset className='hdbt-search--react__filters__fieldset'>
                <legend className='hdbt-search--react__filters__fieldset-legend'>
                  {Drupal.t('Show only', {}, { context: 'Site search' })}
                </legend>
                {BUNDLE_OPTIONS.map(({ value, label }) => (
                  <Checkbox
                    className='hdbt-search--react__filters__checkbox'
                    key={value}
                    id={`site-search-bundle-${value}`}
                    label={label}
                    checked={stagedBundles.includes(value)}
                    onChange={(e) => toggleBundle(value, e.target.checked)}
                    style={defaultCheckboxStyle}
                  />
                ))}
              </fieldset>
              <div className='hdbt-search--react__submit'>
                <Button className='hdbt-search--react__submit-button' type='submit' variant={ButtonVariant.Primary}>
                  {Drupal.t('Filter search results', {}, { context: 'Site search submit' })}
                </Button>
              </div>
            </Accordion>
            <p className='hdbt-search--react__site-search-disclaimer'>
              {Drupal.t('The search uses artificial intelligence.', {}, { context: 'Site search' })}
              {aiRegisterUrl && (
                <>
                  &nbsp;
                  <a href={aiRegisterUrl}>
                    {Drupal.t('Read about the use of AI in search.', {}, { context: 'Site search' })}
                  </a>
                </>
              )}
            </p>
          </div>
        )}
      </form>
    </search>
  );
};

export default FormContainer;
