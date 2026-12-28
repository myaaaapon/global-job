/** 絞り込みの選択肢と件数。マスタを返す API がないため、モックのマスタから作る */

import type { Facet } from '@/components/JobSearch';
import type { Job } from '@/lib/api/types';
import { messages, type Locale } from '@/lib/i18n/messages';
import { CATEGORIES, CONTRACTS, COUNTRIES, REMOTES, TAGS } from '@/lib/mock/jobs';

const SHOWN_TAGS = 7;

export function buildFacets(jobs: Job[], locale: Locale): Facet[] {
  const t = messages[locale];
  const facet = (
    key: Facet['key'],
    title: string,
    options: { id: number; label: string }[],
    idsOf: (job: Job) => number[],
  ): Facet => ({
    key,
    title,
    options: options.map((option) => ({
      ...option,
      count: jobs.filter((job) => idsOf(job).includes(option.id)).length,
    })),
  });
  const localized = (masters: { id: number; name: Record<Locale, string> }[]) =>
    masters.map(({ id, name }) => ({ id, label: name[locale] }));
  const tags = TAGS.slice(0, SHOWN_TAGS).map((label, index) => ({ id: index + 1, label }));

  return [
    facet('category_id', t.f_category, localized(CATEGORIES), (job) => [job.category.id]),
    facet('country_id', t.f_country, localized(COUNTRIES), (job) => [job.company.country.id]),
    facet('remote_id', t.f_remote, localized(REMOTES), (job) => [job.remote.id]),
    facet('contract_type_id', t.f_contract, localized(CONTRACTS), (job) => [job.contract_type.id]),
    facet('tag', t.f_skill, tags, (job) => job.tag.map((tag) => tag.id)),
  ];
}
