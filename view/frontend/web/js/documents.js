(function () {
    'use strict';

    const optionField = '[name^="super_attribute["]';
    const swatchesSelector = '[data-role="swatch-options"]';

    function variantId(value) {
        const id = String(value ?? '');
        return /^[1-9][0-9]*$/.test(id) ? id : '';
    }

    function watchSelection(parentId, update) {
        const form = document.getElementById('product_addtocart_form');
        if (!form || form.querySelector('[name="product"]')?.value !== parentId) {
            return;
        }

        // A deferred theme component can miss changes made before its event listener starts.
        const config = form.querySelector('[data-product-id="' + parentId + '"] > script[type="application/json"]');
        let optionIndex;
        if (config) {
            try {
                const product = JSON.parse(config.textContent);
                if (String(product.productId) === parentId && product.index && product.attributes) {
                    const ids = Object.keys(product.attributes);
                    const choices = Object.entries(product.index);
                    optionIndex = function () {
                        const values = ids.map(id => form.elements.namedItem('super_attribute[' + id + ']')?.value);
                        if (!values.length || !values.every(Boolean)) {
                            return '';
                        }
                        const match = choices.find(([, options]) =>
                            ids.every((id, i) => String(options[id]) === values[i]));
                        return variantId(match?.[0]);
                    };
                }
            } catch (error) {
                // Custom themes can use a different format and still dispatch the selection event.
            }
        }

        let jquery;
        let hasHyvaSelection = false;

        function readSelection() {
            if (optionIndex) {
                update(optionIndex());
                return;
            }
            if (hasHyvaSelection) {
                return;
            }

            const swatches = form.querySelector(swatchesSelector);
            if (swatches) {
                const options = Array.from(swatches.querySelectorAll('.swatch-attribute'));
                const renderer = jquery?.(swatches).data('mage-SwatchRenderer');
                const selected = options.length && options.every(option => option.hasAttribute('data-option-selected'));
                update(variantId(selected ? renderer?.getProductId() : ''));
                return;
            }

            const dropdowns = Array.from(form.querySelectorAll('select.super-attribute-select'));
            const selected = dropdowns.length && dropdowns.every(option => !option.disabled && option.value);
            const simple = form.querySelector('[name="selected_configurable_option"]');
            update(variantId(selected ? simple?.value : ''));
        }

        window.addEventListener('configurable-selection-changed', function (event) {
            const detail = event.detail;
            if (String(detail?.productId) !== parentId) {
                return;
            }

            hasHyvaSelection = true;
            const names = new Set(Array.from(form.querySelectorAll(optionField), option => option.name));
            const selected = names.size && Array.from(names).every(name => {
                const attributeId = name.slice('super_attribute['.length, -1);
                return Boolean(detail.selectedValues?.[attributeId]);
            });
            update(variantId(selected ? detail.productIndex : ''));
        });

        form.addEventListener('change', function (event) {
            if (event.target.matches(optionField)) {
                // Luma updates the selected simple product inside the change handler.
                requestAnimationFrame(readSelection);
            }
        });
        form.addEventListener('reset', function () {
            hasHyvaSelection = false;
            requestAnimationFrame(readSelection);
        });

        const swatches = form.querySelector(swatchesSelector);
        if (swatches && typeof window.require === 'function') {
            window.require(['jquery'], function ($) {
                jquery = $;
                $(swatches).on('swatch.initialized', readSelection);
                readSelection();
            });
        }

        const selectedSimple = form.querySelector('[name="selected_configurable_option"]');
        const selectionObserver = new MutationObserver(readSelection);
        if (selectedSimple) {
            selectionObserver.observe(selectedSimple, { attributes: true, attributeFilter: ['value'] });
        }
        if (swatches) {
            selectionObserver.observe(swatches, {
                attributes: true,
                attributeFilter: ['data-option-selected'],
                childList: true,
                subtree: true
            });
        }
        readSelection();
    }

    function enhance(slot) {
        if (slot.hasAttribute('data-kramkit-documents-enhanced')) {
            return;
        }

        const fallback = slot.querySelector('.kramkit-product-documents-fallback');
        const status = slot.querySelector('[data-kramkit-documents-status]');
        const baseUrl = new URL(fallback.href);
        if (baseUrl.origin !== window.location.origin) {
            return;
        }

        slot.setAttribute('data-kramkit-documents-enhanced', '');
        let variant = '';
        let observer;
        let request;
        let active = false;

        function clear() {
            request?.abort();
            const content = slot.querySelector('[data-kramkit-documents-content]');
            const restoreFocus = content?.contains(document.activeElement);
            fallback.hidden = false;
            if (restoreFocus) {
                fallback.focus({ preventScroll: true });
            }
            content?.remove();
            status.textContent = '';
        }

        async function load(announce = false) {
            active = true;
            clear();
            const url = new URL(fallback.href);
            url.searchParams.set('fragment', '1');
            const controller = new AbortController();
            request = controller;
            try {
                const response = await fetch(url, {
                    cache: 'no-store',
                    credentials: 'same-origin',
                    mode: 'same-origin',
                    redirect: 'error',
                    signal: controller.signal
                });
                if (controller.signal.aborted) {
                    return;
                }
                if (response.status === 204 || response.status === 404) {
                    fallback.hidden = document.activeElement !== fallback;
                    status.textContent = announce ? status.dataset.empty : '';
                    return;
                }
                if (!response.ok || !response.headers.get('Content-Type')?.startsWith('text/html')) {
                    status.textContent = announce ? status.dataset.error : '';
                    return;
                }

                const template = document.createElement('template');
                template.innerHTML = await response.text();
                const content = template.content.firstElementChild;
                if (controller.signal.aborted) {
                    return;
                }
                if (!content?.matches('section[data-kramkit-documents-content]')) {
                    status.textContent = announce ? status.dataset.error : '';
                    return;
                }

                fallback.hidden = document.activeElement !== fallback;
                slot.append(content);
                status.textContent = announce ? status.dataset.updated : '';
            } catch (error) {
                if (!controller.signal.aborted) {
                    status.textContent = announce ? status.dataset.error : '';
                }
            }
        }

        function deferLoad() {
            if (!('IntersectionObserver' in window)) {
                load();
                return;
            }

            observer = new IntersectionObserver(function (entries) {
                if (entries.some(entry => entry.isIntersecting)) {
                    observer.disconnect();
                    load();
                }
            }, { rootMargin: '400px 0px' });
            observer.observe(slot);
        }

        if (slot.dataset.kramkitVariantParent) {
            watchSelection(slot.dataset.kramkitVariantParent, function (selection) {
                if (selection === variant) {
                    return;
                }
                variant = selection;
                const url = new URL(baseUrl);
                if (variant) {
                    url.searchParams.set('variant_id', variant);
                }
                fallback.href = url.href;
                if (active) {
                    load(true);
                }
            });
        }

        window.addEventListener('pagehide', function () {
            observer?.disconnect();
            clear();
            active = false;
        });

        window.addEventListener('pageshow', function (event) {
            if (event.persisted) {
                deferLoad();
            }
        });

        deferLoad();
    }

    function initialize() {
        document.querySelectorAll('[data-kramkit-documents]').forEach(enhance);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initialize, { once: true });
    } else {
        initialize();
    }
}());
