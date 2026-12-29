/** 絞り込みの選択肢と件数。件数は API の meta.facets を使う */

import type { Facet } from '@/components/JobSearch';
import { CATEGORIES, CONTRACT_TYPES, REMOTE_TYPES, type Master } from '@/lib/api/masters';
import type { FacetCounts } from '@/lib/api/types';
import { countryName } from '@/lib/format';
import { messages, type Locale } from '@/lib/i18n/messages';

export function buildFacets(counts: FacetCounts, locale: Locale): Facet[] {
  const t = messages[locale];
  const enumFacet = (
    key: 'categories' | 'remote_types' | 'contract_types',
    title: string,
    masters: readonly Master[],
  ): Facet => ({
    key,
    title,
    options: masters.map(({ id, name }) => ({
      value: id,
      label: name[locale],
      count: counts[key].find((item) => item.id === id)?.count ?? 0,
    })),
  });

  return [
    enumFacet('categories', t.f_category, CATEGORIES),
    {
      key: 'company_country_codes',
      title: t.f_country,
      options: counts.company_country_codes.map(({ code, count }) => ({
        value: code,
        label: countryName(code, locale),
        count,
      })),
    },
    enumFacet('remote_types', t.f_remote, REMOTE_TYPES),
    enumFacet('contract_types', t.f_contract, CONTRACT_TYPES),
    {
      key: 'tags',
      title: t.f_skill,
      options: counts.tags.map(({ id, name, count }) => ({ value: id, label: name, count })),
    },
  ];
}
