import Image from 'next/image';
import { messages, type Locale } from '@/lib/i18n/messages';
import { NEWS } from '@/lib/mock/content';
import styles from './JobDetail.module.css';
import ui from './ui.module.css';

export function NewsPanel({ locale }: { locale: Locale }) {
  return (
    <div className={ui.panel}>
      <h2>{messages[locale].news}</h2>
      <ul className={styles.news}>
        {NEWS.map((item) => (
          <li key={item.img}>
            <Image src={item.img} alt="" width={64} height={46} />
            <div>
              <div className={styles.newsDate}>{item.d}</div>
              <h3>
                <a href="#">{item.t[locale]}</a>
              </h3>
            </div>
          </li>
        ))}
      </ul>
    </div>
  );
}
