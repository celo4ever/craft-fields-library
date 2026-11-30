import { computed } from 'vue';
import { BASE_STOP, colorHex } from './model';
import { STOP_NAMES } from './scale';
import { useBrandStore } from './store';
import type { BrandModel } from './types';

/**
 * @pre a Brand store is active (useBrandStore()).
 * @post Returns what every colour group's fields share: `base(slug)`, the hex of the group's 500 stop it is edited by
 *       ('' for none); `groupError(slug, field)`, the server's error at the group's name or role
 *       ('colorGroups.<i>.<field>') or, for 'hex', at its 500 stop ('colors.<i>.hex'), else null; and
 *       `stopKeys(...slugs)`, the provenance keys of those groups' stops, which a card's Figma summary counts.
 */
export function useGroupFields() {
  const brand = useBrandStore();
  const d = computed(() => brand.draft as BrandModel);

  const base = (slug: string): string => colorHex(d.value, `${slug}-${BASE_STOP}`);

  const groupError = (slug: string, field: 'name' | 'role' | 'hex'): string | null =>
    field === 'hex'
      ? brand.errorFor(`colors.${d.value.colors.findIndex((c) => c.slug === `${slug}-${BASE_STOP}`)}.hex`)
      : brand.errorFor(`colorGroups.${d.value.colorGroups.findIndex((g) => g.slug === slug)}.${field}`);

  const stopKeys = (...slugs: string[]): string[] => slugs.flatMap((slug) => STOP_NAMES.map((stop) => `color:${slug}-${stop}`));

  return { base, groupError, stopKeys };
}
