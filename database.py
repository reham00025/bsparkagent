"""
database.py
-----------
Lightweight SQLite persistence layer.

Tables
------
posted_articles  — de-duplication; stores every article we have posted and on
                   which platform.  The scheduler queries this on startup so
                   state survives restarts.

post_history     — full post records with engagement metrics that can be updated
                   later via platform analytics endpoints.

activity_log     — append-only event log consumed by the dashboard.

No external ORM is required: we use the stdlib sqlite3 module directly so the
project remains deployable on any plain Python 3.8+ environment without extra
dependencies.  A SQLAlchemy migration layer can be layered on later if needed.
"""

import sqlite3
import logging
import os
from datetime import datetime, timedelta
from typing import Dict, List, Optional

from config import Config

logger = logging.getLogger(__name__)


def _db_path() -> str:
    """Return the local file-system path for the SQLite database.

    When DATABASE_URL is the default ``sqlite:///news_agent.db`` we strip the
    scheme prefix.  Any other scheme (postgres://, mysql://) is ignored here —
    the app stays on SQLite until the full SQLAlchemy layer is added.
    """
    url = Config.DATABASE_URL or 'sqlite:///news_agent.db'
    if url.startswith('sqlite:///'):
        return url[len('sqlite:///'):]
    if url.startswith('sqlite://'):
        return url[len('sqlite://'):]
    return 'news_agent.db'


class Database:
    """Thin wrapper around sqlite3 providing the persistence interface used by
    the scheduler, social poster, and dashboard."""

    def __init__(self):
        self.db_file = _db_path()
        self._init_db()

    # ------------------------------------------------------------------
    # Schema initialisation
    # ------------------------------------------------------------------

    def _init_db(self):
        with self._conn() as conn:
            conn.executescript("""
                CREATE TABLE IF NOT EXISTS posted_articles (
                    id            INTEGER PRIMARY KEY AUTOINCREMENT,
                    article_id    TEXT    NOT NULL,
                    platform      TEXT    NOT NULL,
                    title         TEXT,
                    link          TEXT,
                    posted_at     TEXT    NOT NULL,
                    UNIQUE(article_id, platform)
                );

                CREATE TABLE IF NOT EXISTS post_history (
                    id            INTEGER PRIMARY KEY AUTOINCREMENT,
                    article_id    TEXT    NOT NULL,
                    platform      TEXT    NOT NULL,
                    title         TEXT,
                    link          TEXT,
                    post_text     TEXT,
                    image_path    TEXT,
                    posted_at     TEXT    NOT NULL,
                    likes         INTEGER DEFAULT 0,
                    comments      INTEGER DEFAULT 0,
                    shares        INTEGER DEFAULT 0,
                    impressions   INTEGER DEFAULT 0,
                    platform_post_id TEXT
                );

                CREATE TABLE IF NOT EXISTS activity_log (
                    id            INTEGER PRIMARY KEY AUTOINCREMENT,
                    event_time    TEXT    NOT NULL,
                    level         TEXT    NOT NULL DEFAULT 'info',
                    message       TEXT    NOT NULL,
                    platform      TEXT
                );

                CREATE TABLE IF NOT EXISTS articles_cache (
                    id            INTEGER PRIMARY KEY AUTOINCREMENT,
                    article_id    TEXT    NOT NULL UNIQUE,
                    title         TEXT,
                    description   TEXT,
                    link          TEXT,
                    source        TEXT,
                    category      TEXT,
                    published_at  TEXT,
                    image_url     TEXT,
                    fetched_at    TEXT    NOT NULL
                );
            """)
        logger.info(f"Database initialised at: {self.db_file}")

    # ------------------------------------------------------------------
    # Connection helper
    # ------------------------------------------------------------------

    def _conn(self) -> sqlite3.Connection:
        conn = sqlite3.connect(self.db_file)
        conn.row_factory = sqlite3.Row
        conn.execute("PRAGMA journal_mode=WAL")
        return conn

    # ------------------------------------------------------------------
    # De-duplication
    # ------------------------------------------------------------------

    def get_all_posted_ids(self) -> List[str]:
        """Return all article IDs we have ever successfully posted."""
        with self._conn() as conn:
            rows = conn.execute(
                "SELECT DISTINCT article_id FROM posted_articles"
            ).fetchall()
        return [r['article_id'] for r in rows]

    def is_posted(self, article_id: str, platform: str) -> bool:
        with self._conn() as conn:
            row = conn.execute(
                "SELECT 1 FROM posted_articles WHERE article_id=? AND platform=?",
                (article_id, platform)
            ).fetchone()
        return row is not None

    # ------------------------------------------------------------------
    # Recording posts
    # ------------------------------------------------------------------

    def record_post(
        self,
        article_id: str,
        platform: str,
        title: str = '',
        link: str = '',
        post_text: str = '',
        image_path: str = '',
        posted_at: Optional[str] = None,
        platform_post_id: str = ''
    ):
        """Record a successfully published post."""
        ts = posted_at or datetime.now().isoformat()
        with self._conn() as conn:
            # De-duplication table (INSERT OR IGNORE to handle races)
            conn.execute(
                """
                INSERT OR IGNORE INTO posted_articles
                    (article_id, platform, title, link, posted_at)
                VALUES (?, ?, ?, ?, ?)
                """,
                (article_id, platform, title, link, ts)
            )

            # Full post history
            conn.execute(
                """
                INSERT INTO post_history
                    (article_id, platform, title, link, post_text,
                     image_path, posted_at, platform_post_id)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                """,
                (article_id, platform, title, link, post_text,
                 image_path, ts, platform_post_id)
            )

        self.log_activity(f"Posted to {platform}: {title[:80]}", platform=platform)

    # ------------------------------------------------------------------
    # Engagement metrics update
    # ------------------------------------------------------------------

    def update_engagement(
        self,
        post_history_id: int,
        likes: int = 0,
        comments: int = 0,
        shares: int = 0,
        impressions: int = 0
    ):
        with self._conn() as conn:
            conn.execute(
                """
                UPDATE post_history
                   SET likes=?, comments=?, shares=?, impressions=?
                 WHERE id=?
                """,
                (likes, comments, shares, impressions, post_history_id)
            )

    # ------------------------------------------------------------------
    # Dashboard queries
    # ------------------------------------------------------------------

    def get_post_history(
        self,
        limit: int = 50,
        platform: Optional[str] = None
    ) -> List[Dict]:
        """Return recent post history, optionally filtered by platform."""
        with self._conn() as conn:
            if platform:
                rows = conn.execute(
                    """
                    SELECT * FROM post_history
                     WHERE platform=?
                     ORDER BY posted_at DESC
                     LIMIT ?
                    """,
                    (platform, limit)
                ).fetchall()
            else:
                rows = conn.execute(
                    """
                    SELECT * FROM post_history
                     ORDER BY posted_at DESC
                     LIMIT ?
                    """,
                    (limit,)
                ).fetchall()
        return [dict(r) for r in rows]

    def get_posts_today(self) -> int:
        """Count posts made today (UTC)."""
        today = datetime.utcnow().strftime('%Y-%m-%d')
        with self._conn() as conn:
            row = conn.execute(
                "SELECT COUNT(*) as cnt FROM post_history WHERE posted_at LIKE ?",
                (f"{today}%",)
            ).fetchone()
        return row['cnt'] if row else 0

    def get_total_posts(self) -> int:
        with self._conn() as conn:
            row = conn.execute(
                "SELECT COUNT(*) as cnt FROM post_history"
            ).fetchone()
        return row['cnt'] if row else 0

    def get_platform_breakdown(self) -> Dict[str, int]:
        """Return post count per platform."""
        with self._conn() as conn:
            rows = conn.execute(
                "SELECT platform, COUNT(*) as cnt FROM post_history GROUP BY platform"
            ).fetchall()
        return {r['platform']: r['cnt'] for r in rows}

    def get_engagement_totals(self) -> Dict[str, int]:
        """Aggregate engagement across all posts."""
        with self._conn() as conn:
            row = conn.execute(
                """
                SELECT
                    COALESCE(SUM(likes),       0) as total_likes,
                    COALESCE(SUM(comments),    0) as total_comments,
                    COALESCE(SUM(shares),      0) as total_shares,
                    COALESCE(SUM(impressions), 0) as total_impressions
                FROM post_history
                """
            ).fetchone()
        return dict(row) if row else {}

    def get_posting_activity(self, hours: int = 24) -> List[Dict]:
        """Return hourly post counts for the last N hours."""
        cutoff = (datetime.utcnow() - timedelta(hours=hours)).isoformat()
        with self._conn() as conn:
            rows = conn.execute(
                """
                SELECT
                    SUBSTR(posted_at, 1, 13) as hour_bucket,
                    COUNT(*) as post_count
                FROM post_history
                WHERE posted_at >= ?
                GROUP BY hour_bucket
                ORDER BY hour_bucket
                """,
                (cutoff,)
            ).fetchall()
        return [dict(r) for r in rows]

    def get_recent_activity_log(self, limit: int = 20) -> List[Dict]:
        """Return the most recent activity log entries."""
        with self._conn() as conn:
            rows = conn.execute(
                """
                SELECT * FROM activity_log
                 ORDER BY event_time DESC
                 LIMIT ?
                """,
                (limit,)
            ).fetchall()
        return [dict(r) for r in rows]

    # ------------------------------------------------------------------
    # Article cache
    # ------------------------------------------------------------------

    def cache_articles(self, articles: List[Dict]):
        """Cache fetched articles for the dashboard news feed."""
        ts = datetime.now().isoformat()
        with self._conn() as conn:
            for a in articles:
                article_id = a.get('link') or a.get('title', '')
                conn.execute(
                    """
                    INSERT OR REPLACE INTO articles_cache
                        (article_id, title, description, link, source,
                         category, published_at, image_url, fetched_at)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
                    """,
                    (
                        article_id,
                        a.get('title', ''),
                        a.get('description', ''),
                        a.get('link', ''),
                        a.get('source', ''),
                        a.get('category', ''),
                        str(a.get('published', '')),
                        a.get('image_url', ''),
                        ts
                    )
                )

    def get_cached_articles(self, limit: int = 50) -> List[Dict]:
        """Return recently cached articles."""
        with self._conn() as conn:
            rows = conn.execute(
                """
                SELECT * FROM articles_cache
                 ORDER BY fetched_at DESC
                 LIMIT ?
                """,
                (limit,)
            ).fetchall()
        return [dict(r) for r in rows]

    # ------------------------------------------------------------------
    # Activity logging
    # ------------------------------------------------------------------

    def log_activity(self, message: str, level: str = 'info',
                     platform: Optional[str] = None):
        with self._conn() as conn:
            conn.execute(
                """
                INSERT INTO activity_log (event_time, level, message, platform)
                VALUES (?, ?, ?, ?)
                """,
                (datetime.now().isoformat(), level, message, platform)
            )

    # ------------------------------------------------------------------
    # Maintenance
    # ------------------------------------------------------------------

    def purge_old_records(self, days: int = 90):
        """Remove records older than *days* days from the history tables."""
        cutoff = (datetime.utcnow() - timedelta(days=days)).isoformat()
        with self._conn() as conn:
            conn.execute(
                "DELETE FROM post_history WHERE posted_at < ?", (cutoff,)
            )
            conn.execute(
                "DELETE FROM activity_log WHERE event_time < ?", (cutoff,)
            )
            conn.execute(
                "DELETE FROM articles_cache WHERE fetched_at < ?", (cutoff,)
            )
        logger.info(f"Purged records older than {days} days")
