import Link from 'next/link';
import type { RequestContext } from '@/lib/api/jobs';
import { CATEGORIES, CONTRACT_TYPES, masterName, REMOTE_TYPES } from '@/lib/api/masters';
import type { Job } from '@/lib/api/types';
import { ago, formatSalary, isNew, locationName } from '@/lib/format';
import { messages } from '@/lib/i18n/messages';
import styles from './JobList.module.css';
import { SaveButton } from './SaveButton';
import ui from './ui.module.css';

/** 会社ロゴの代わりに頭文字を出す。色は会社名から決める */
function Monogram({ name }: { name: string }) {
  const [first = '', second] = name.split(' ');
  const initials = (first.charAt(0) + (second ? second.charAt(0) : first.charAt(1))).toUpperCase();
  let hash = 0;
  for (const char of name) hash = (hash * 31 + char.charCodeAt(0)) | 0;
  const colors = [
    styles.logo1,
    styles.logo2,
    styles.logo3,
    styles.logo4,
    styles.logo5,
    styles.logo6,
  ];
  return <div className={colors[Math.abs(hash) % colors.length]}>{initials}</div>;
}

function JobRow({ job, context }: { job: Job; context: RequestContext }) {
  const t = messages[context.locale];
  const href = `/jobs/${job.id}`;
  const { locale } = context;
  const pay = job.salary && formatSalary(job.salary, locale, t);
  const [location, ...others] = job.locations;
  return (
    <article className={styles.job}>
      <Monogram name={job.company.name} />
      <div className={styles.head}>
        <h3 className={styles.title}>
          <Link href={href}>{job.title}</Link>
          {isNew(job.published_on) && (
            <span className={styles.badge}>
              <i>{t.new_badge}</i>
            </span>
          )}
        </h3>
        <div className={styles.org}>
          {job.company.name}
          {location && (
            <>
              <span className={styles.sep}>|</span>
              {locationName(location, locale)}
              {others.length > 0 &&
                ` ${t.more_locations.replace('{count}', String(others.length))}`}
            </>
          )}
        </div>
      </div>
      <div className={styles.pay}>
        {!job.salary ? (
          <span className={styles.lock}>{t.locked_short}</span>
        ) : pay ? (
          <>
            <b>{pay.amount}</b>
            <small>{pay.period}</small>
          </>
        ) : (
          <small>
            {t.pay}: {t.not_stated}
          </small>
        )}
      </div>
      <div className={styles.detail}>
        <dl className={styles.facts}>
          <div>
            <dt>{t.f_job}</dt>
            <dd>{masterName(CATEGORIES, job.category, locale)}</dd>
          </div>
          <div>
            <dt>{t.f_work}</dt>
            <dd>{masterName(REMOTE_TYPES, job.remote_type, locale)}</dd>
          </div>
          <div>
            <dt>{t.f_type}</dt>
            <dd>{masterName(CONTRACT_TYPES, job.contract_type, locale)}</dd>
          </div>
        </dl>
        <div className={styles.tags}>
          {job.tags.map((tag) => (
            <span key={tag.id} className={ui.tag}>
              {tag.name}
            </span>
          ))}
        </div>
        <p className={styles.excerpt}>{job.description.split('\n')[0]}</p>
      </div>
      <div className={styles.foot}>
        {job.published_on && (
          <span className={styles.when}>
            {t.updated} {ago(job.published_on, t)}
          </span>
        )}
        <span className={styles.actions}>
          <SaveButton id={job.id} save={t.save} saved={t.saved} />
          <Link className={ui.btnLine} href={href}>
            {t.view_detail}
          </Link>
        </span>
      </div>
    </article>
  );
}

export function JobList({ jobs, context }: { jobs: Job[]; context: RequestContext }) {
  if (jobs.length === 0) {
    return (
      <div className={ui.panel}>
        <div className={`${ui.pad} ${styles.empty}`}>{messages[context.locale].no_result}</div>
      </div>
    );
  }
  return (
    <div className={styles.list}>
      {jobs.map((job) => (
        <JobRow key={job.id} job={job} context={context} />
      ))}
    </div>
  );
}
