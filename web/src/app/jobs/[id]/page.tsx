import type { Metadata } from 'next';
import Image from 'next/image';
import Link from 'next/link';
import { notFound } from 'next/navigation';
import { cache } from 'react';
import { ApiErrorPanel } from '@/components/ApiErrorPanel';
import styles from '@/components/JobDetail.module.css';
import { JobList } from '@/components/JobList';
import { NewsPanel } from '@/components/NewsPanel';
import { PendingLink } from '@/components/PendingLink';
import ui from '@/components/ui.module.css';
import { ApiError } from '@/lib/api/client';
import { getJob } from '@/lib/api/jobs';
import { CATEGORIES, CONTRACT_TYPES, masterName, REMOTE_TYPES } from '@/lib/api/masters';
import { ago, countryName, formatSalary, locationName } from '@/lib/format';
import { messages } from '@/lib/i18n/messages';
import { countryPhoto } from '@/lib/photos';
import { getPreferences } from '@/lib/preferences';

/** generateMetadata と本体で、API の呼び出しを1回にする */
const fetchJob = cache((id: number) =>
  getJob(id).catch((error: unknown) => {
    if (error instanceof ApiError) return error;
    throw error;
  }),
);

async function load(params: PageProps<'/jobs/[id]'>['params']) {
  const context = await getPreferences();
  const id = Number((await params).id);
  const job = await fetchJob(id);
  if (!job) notFound();
  return { context, id, job };
}

export async function generateMetadata({ params }: PageProps<'/jobs/[id]'>): Promise<Metadata> {
  const { context, job } = await load(params);
  return { title: job instanceof ApiError ? messages[context.locale].nav_search : job.title };
}

export default async function JobDetailPage({ params }: PageProps<'/jobs/[id]'>) {
  const { context, id, job } = await load(params);
  const { locale } = context;
  const t = messages[locale];
  if (job instanceof ApiError) {
    return <ApiErrorPanel status={job.status} locale={locale} retryHref={`/jobs/${id}`} />;
  }
  const country = job.company.country && countryName(job.company.country.code, locale);
  const photoCode = job.company.country?.code ?? job.locations[0]?.country_code;
  const photo = photoCode ? countryPhoto(photoCode) : undefined;
  const pay = job.salary && formatSalary(job.salary, locale, t);
  return (
    <>
      <div className={ui.wrap}>
        <div className={ui.crumb}>
          <Link href="/">{t.breadcrumb_home}</Link>
          <span>›</span>
          <Link href="/jobs">{t.breadcrumb_search}</Link>
          <span>›</span>
          {job.title}
        </div>
      </div>
      <main className={`${ui.wrap} ${ui.main}`}>
        <div className={ui.colsRail}>
          <div>
            <article className={ui.panel}>
              {/** 写真があるのは一部の国だけで、ないときに空の帯を出さない */}
              {photo && (
                <div className={styles.cover}>
                  <Image
                    src={photo}
                    alt=""
                    fill
                    sizes="(max-width: 57.5rem) 100vw, 52.5rem"
                    preload
                  />
                </div>
              )}
              <div className={styles.head}>
                <h1>{job.title}</h1>
                <div className={styles.org}>
                  {job.company.name}
                  {country && `　${country}`}
                </div>
              </div>
              <table className={styles.spec}>
                <tbody>
                  <tr>
                    <th>{t.f_job}</th>
                    <td>{masterName(CATEGORIES, job.category, locale)}</td>
                  </tr>
                  <tr>
                    <th>{t.pay}</th>
                    <td>
                      {!job.salary ? (
                        <span>{t.locked}</span>
                      ) : pay ? (
                        <>
                          <b>{pay.amount}</b> {pay.period}
                          {job.salary.raw && (
                            <div className={styles.source}>
                              {t.pay_raw}: {job.salary.raw}
                            </div>
                          )}
                        </>
                      ) : (
                        <span>{t.not_stated}</span>
                      )}
                    </td>
                  </tr>
                  <tr>
                    <th>{t.f_loc}</th>
                    <td>
                      {job.locations.length === 0
                        ? t.not_stated
                        : job.locations.map((location, index) => (
                            <div key={index}>{locationName(location, locale)}</div>
                          ))}
                    </td>
                  </tr>
                  <tr>
                    <th>{t.f_work}</th>
                    <td>{masterName(REMOTE_TYPES, job.remote_type, locale)}</td>
                  </tr>
                  <tr>
                    <th>{t.f_type}</th>
                    <td>{masterName(CONTRACT_TYPES, job.contract_type, locale)}</td>
                  </tr>
                  <tr>
                    <th>{t.f_skills}</th>
                    <td>
                      {job.tags.map((tag) => (
                        <span key={tag.id}>
                          <span className={ui.tag}>{tag.name}</span>{' '}
                        </span>
                      ))}
                    </td>
                  </tr>
                  {job.published_on && (
                    <tr>
                      <th>{t.updated}</th>
                      <td>{ago(job.published_on, t)}</td>
                    </tr>
                  )}
                </tbody>
              </table>
              <div className={styles.prose}>
                <h2>{t.detail_desc}</h2>
                {job.description.split(/\r?\n\s*\n/).map((paragraph, index) => (
                  <p key={index}>{paragraph}</p>
                ))}
              </div>
            </article>
            <h2 className={ui.sectionHeading}>{t.related}</h2>
            <JobList jobs={job.related_jobs} context={context} />
          </div>
          <aside>
            <div className={`${ui.panel} ${styles.applyCard}`}>
              <div className={ui.pad}>
                {job.salary ? (
                  <>
                    <div className={pay ? styles.amount : styles.per}>
                      {pay ? pay.amount : `${t.pay}: ${t.not_stated}`}
                    </div>
                    {pay && <div className={styles.per}>{pay.period}</div>}
                    {job.url && (
                      <>
                        <a
                          className={ui.btnBlock}
                          href={job.url}
                          target="_blank"
                          rel="noopener noreferrer"
                        >
                          {t.apply}
                        </a>
                        <p className={styles.note}>{t.apply_note}</p>
                      </>
                    )}
                  </>
                ) : (
                  <div className={styles.locked}>
                    <p>
                      <b>{t.unlock_h}</b>
                      <br />
                      {t.unlock_p}
                    </p>
                    <PendingLink className={ui.btnBlock} title={t.not_ready}>
                      {t.unlock_btn}
                    </PendingLink>
                  </div>
                )}
              </div>
            </div>
            <div className={styles.railGap}>
              <NewsPanel locale={context.locale} />
            </div>
          </aside>
        </div>
      </main>
    </>
  );
}
