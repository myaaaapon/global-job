import type { Metadata } from 'next';
import Image from 'next/image';
import Link from 'next/link';
import { notFound } from 'next/navigation';
import styles from '@/components/JobDetail.module.css';
import { JobList } from '@/components/JobList';
import { NewsPanel } from '@/components/NewsPanel';
import { PendingLink } from '@/components/PendingLink';
import ui from '@/components/ui.module.css';
import { getJob } from '@/lib/api/jobs';
import { ago } from '@/lib/format';
import { messages } from '@/lib/i18n/messages';
import { countryPhoto } from '@/lib/mock/jobs';
import { getPreferences } from '@/lib/preferences';

async function load(params: PageProps<'/jobs/[id]'>['params']) {
  const context = await getPreferences();
  const job = await getJob(Number((await params).id), context);
  if (!job) notFound();
  return { context, job };
}

export async function generateMetadata({ params }: PageProps<'/jobs/[id]'>): Promise<Metadata> {
  const { job } = await load(params);
  return { title: job.title };
}

export default async function JobDetailPage({ params }: PageProps<'/jobs/[id]'>) {
  const { context, job } = await load(params);
  const t = messages[context.locale];
  const photo = countryPhoto(job.company.country.id);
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
              <div className={styles.cover}>
                {photo && (
                  <Image
                    src={photo}
                    alt=""
                    fill
                    sizes="(max-width: 57.5rem) 100vw, 52.5rem"
                    preload
                  />
                )}
              </div>
              <div className={styles.head}>
                <h1>{job.title}</h1>
                <div className={styles.org}>
                  {job.company.name}　{job.company.country.name}・{job.company.address}
                </div>
              </div>
              <table className={styles.spec}>
                <tbody>
                  <tr>
                    <th>{t.f_job}</th>
                    <td>{job.category.name}</td>
                  </tr>
                  <tr>
                    <th>{t.pay}</th>
                    <td>
                      {job.price ? (
                        <>
                          <b>{job.price}</b> {t.pay_year}
                        </>
                      ) : (
                        <span>{t.locked}</span>
                      )}
                    </td>
                  </tr>
                  <tr>
                    <th>{t.f_loc}</th>
                    <td>
                      {job.company.country.name}　{job.company.address}
                    </td>
                  </tr>
                  <tr>
                    <th>{t.f_work}</th>
                    <td>{job.remote.name}</td>
                  </tr>
                  <tr>
                    <th>{t.f_type}</th>
                    <td>{job.contract_type.name}</td>
                  </tr>
                  <tr>
                    <th>{t.f_skills}</th>
                    <td>
                      {job.tag.map((tag) => (
                        <span key={tag.id}>
                          <span className={ui.tag}>{tag.name}</span>{' '}
                        </span>
                      ))}
                    </td>
                  </tr>
                  {job.published_at && (
                    <tr>
                      <th>{t.updated}</th>
                      <td>{ago(job.published_at, t)}</td>
                    </tr>
                  )}
                </tbody>
              </table>
              <div className={styles.prose}>
                <h2>{t.detail_desc}</h2>
                {job.body.split('\n\n').map((paragraph) => (
                  <p key={paragraph}>{paragraph}</p>
                ))}
              </div>
            </article>
            <h2 className={ui.sectionHeading}>{t.related}</h2>
            <JobList jobs={job.relate} context={context} />
          </div>
          <aside>
            <div className={`${ui.panel} ${styles.applyCard}`}>
              <div className={ui.pad}>
                {job.price && job.url ? (
                  <>
                    <div className={styles.amount}>{job.price}</div>
                    <div className={styles.per}>{t.pay_year}</div>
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
