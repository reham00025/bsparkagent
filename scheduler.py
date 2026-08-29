import schedule
import time
import logging
from datetime import datetime, timedelta
from typing import Dict, List, Optional
import threading
import os
import glob

from config import Config
from news_fetcher import NewsFetcher
from content_generator import ContentGenerator
from image_generator import ImageGenerator
from social_media_poster import SocialMediaPoster
from database import Database

logger = logging.getLogger(__name__)


class NewsAgentScheduler:
    def __init__(self):
        self.news_fetcher = NewsFetcher()
        self.content_generator = ContentGenerator()
        self.image_generator = ImageGenerator()
        self.social_poster = SocialMediaPoster()
        self.db = Database()
        self.posting_schedule = Config.POSTING_SCHEDULE
        self.max_posts_per_day = Config.MAX_POSTS_PER_DAY
        # In-memory cache keyed by article URL/title; persisted records live in DB
        self._posted_ids_cache: set = set(self.db.get_all_posted_ids())
        self.daily_news: List[Dict] = []
        self.prepared_content: Dict[str, List] = {}

    # ------------------------------------------------------------------
    # Public entry points
    # ------------------------------------------------------------------

    def start_scheduler(self):
        """Start the automated scheduling system."""
        logger.info("Starting News Agent Scheduler...")
        self._setup_daily_schedules()
        self._setup_platform_schedules()

        while True:
            schedule.run_pending()
            time.sleep(60)   # Check every minute

    def post_now(self, target_platform: Optional[str] = None):
        """Post content immediately (for testing or manual triggers).

        Note: The parameter is named *target_platform* to avoid shadowing
        the 'platform' loop variable used inside this method.
        """
        try:
            logger.info("Posting content now...")

            recent_news = self.news_fetcher.get_recent_news(hours=6)
            if not recent_news:
                logger.warning("No recent news found")
                return

            article = recent_news[0]

            platforms = (
                [target_platform] if target_platform
                else list(self.posting_schedule.keys())
            )

            for platform in platforms:   # 'platform' is loop variable — no shadowing
                try:
                    post_data = self.content_generator.generate_post_content(article, platform)
                    image_prompt = post_data.get('image_prompt', f"Tech news: {article['title']}")
                    image_path = (
                        f"images/immediate_{platform}_{datetime.now().strftime('%Y%m%d_%H%M%S')}.png"
                    )

                    generated_image = self.image_generator.generate_image(image_prompt, image_path)
                    if generated_image:
                        optimized_image = self.image_generator.optimize_for_platform(
                            generated_image, platform
                        )
                        post_data['image_path'] = optimized_image

                    success = self.social_poster.post_to_platform(
                        platform, post_data, post_data.get('image_path')
                    )

                    if success:
                        article_id = article.get('link') or article.get('title', '')
                        self._mark_posted(article_id, platform, article, post_data)
                        logger.info(f"Successfully posted to {platform}")
                    else:
                        logger.error(f"Failed to post to {platform}")

                except Exception as e:
                    logger.error(f"Error posting to {platform}: {e}")

        except Exception as e:
            logger.error(f"Error in immediate posting: {e}")

    def get_schedule_status(self) -> Dict:
        """Return current schedule status."""
        return {
            'next_runs': schedule.get_jobs(),
            'posted_articles_count': len(self._posted_ids_cache),
            'prepared_content_count': {p: len(v) for p, v in self.prepared_content.items()},
            'daily_news_count': len(self.daily_news)
        }

    # ------------------------------------------------------------------
    # Internal scheduling
    # ------------------------------------------------------------------

    def _setup_daily_schedules(self):
        schedule.every().day.at("06:00").do(self._fetch_and_prepare_daily_news)
        schedule.every().day.at("07:00").do(self._generate_daily_summary)
        schedule.every().sunday.at("02:00").do(self._cleanup_old_data)

    def _setup_platform_schedules(self):
        for platform, times in self.posting_schedule.items():
            for time_str in times:
                schedule.every().day.at(time_str).do(
                    self._post_scheduled_content, platform
                )
                logger.info(f"Scheduled {platform} post at {time_str}")

    # ------------------------------------------------------------------
    # Core operations
    # ------------------------------------------------------------------

    def _fetch_and_prepare_daily_news(self):
        try:
            logger.info("Fetching daily news...")
            recent_news = self.news_fetcher.get_recent_news(hours=24)

            if not recent_news:
                logger.warning("No recent news found")
                return

            self.daily_news = recent_news
            self._generate_content_for_articles(recent_news[:self.max_posts_per_day])
            logger.info(f"Prepared {len(recent_news)} articles for daily posting")

        except Exception as e:
            logger.error(f"Error fetching daily news: {e}")

    def _generate_content_for_articles(self, articles: List[Dict]):
        try:
            self.prepared_content = {}

            for article in articles:
                article_id = article.get('link') or article.get('title', '')

                if article_id in self._posted_ids_cache:
                    logger.debug(f"Skipping already-posted article: {article_id[:60]}")
                    continue

                for platform in self.posting_schedule:
                    try:
                        post_data = self.content_generator.generate_post_content(article, platform)
                        image_prompt = post_data.get('image_prompt', f"Tech news: {article['title']}")
                        image_path = (
                            f"images/{platform}_{datetime.now().strftime('%Y%m%d_%H%M%S')}.png"
                        )

                        generated_image = self.image_generator.generate_image(image_prompt, image_path)
                        if generated_image:
                            optimized = self.image_generator.optimize_for_platform(
                                generated_image, platform
                            )
                            post_data['image_path'] = optimized

                        self.prepared_content.setdefault(platform, []).append({
                            'post_data': post_data,
                            'article': article,
                            'image_path': post_data.get('image_path')
                        })

                        logger.info(
                            f"Generated content for {platform}: {article['title'][:50]}..."
                        )

                    except Exception as e:
                        logger.error(f"Error generating content for {platform}: {e}")

            logger.info(
                f"Generated content for {len(articles)} articles "
                f"across {len(self.posting_schedule)} platforms"
            )

        except Exception as e:
            logger.error(f"Error in _generate_content_for_articles: {e}")

    def _post_scheduled_content(self, platform: str):
        try:
            logger.info(f"Posting scheduled content for {platform}...")

            platform_content = self.prepared_content.get(platform)
            if not platform_content:
                logger.warning(f"No prepared content for {platform}")
                return

            post_item = platform_content.pop(0)
            post_data = post_item['post_data']
            article = post_item['article']
            image_path = post_item.get('image_path')

            success = self.social_poster.post_to_platform(platform, post_data, image_path)

            if success:
                article_id = article.get('link') or article.get('title', '')
                self._mark_posted(article_id, platform, article, post_data)
                logger.info(f"Successfully posted to {platform}: {article['title'][:50]}...")
            else:
                logger.error(f"Failed to post to {platform}")

        except Exception as e:
            logger.error(f"Error posting scheduled content for {platform}: {e}")

    def _generate_daily_summary(self):
        try:
            logger.info("Generating daily summary...")

            if not self.daily_news:
                logger.warning("No daily news available for summary")
                return

            summary_data = self.content_generator.generate_daily_summary(self.daily_news)
            summary_image_prompt = "Daily tech news summary, professional layout, modern design"
            summary_image_path = f"images/daily_summary_{datetime.now().strftime('%Y%m%d')}.png"

            generated_image = self.image_generator.generate_image(
                summary_image_prompt, summary_image_path
            )
            if generated_image:
                optimized = self.image_generator.optimize_for_platform(generated_image, 'linkedin')
                summary_data['image_path'] = optimized

            success = self.social_poster.post_to_platform(
                'linkedin', summary_data, summary_data.get('image_path')
            )

            if success:
                logger.info("Successfully posted daily summary to LinkedIn")
            else:
                logger.error("Failed to post daily summary")

        except Exception as e:
            logger.error(f"Error generating daily summary: {e}")

    def _cleanup_old_data(self):
        try:
            logger.info("Cleaning up old data...")
            cutoff = datetime.now() - timedelta(days=30)

            for image_file in glob.glob("images/*.png"):
                file_time = datetime.fromtimestamp(os.path.getctime(image_file))
                if file_time < cutoff:
                    try:
                        os.remove(image_file)
                        logger.info(f"Removed old image: {image_file}")
                    except Exception as e:
                        logger.error(f"Error removing {image_file}: {e}")

            # Purge very old posted records from DB (optional)
            self.db.purge_old_records(days=90)
            logger.info("Cleanup completed")

        except Exception as e:
            logger.error(f"Error during cleanup: {e}")

    # ------------------------------------------------------------------
    # Persistence helper
    # ------------------------------------------------------------------

    def _mark_posted(self, article_id: str, platform: str,
                     article: Dict, post_data: Dict):
        """Record a successfully posted article in the DB and local cache."""
        self._posted_ids_cache.add(article_id)
        self.db.record_post(
            article_id=article_id,
            platform=platform,
            title=article.get('title', ''),
            link=article.get('link', ''),
            post_text=post_data.get('post_text', ''),
            posted_at=datetime.now().isoformat()
        )


if __name__ == "__main__":
    scheduler = NewsAgentScheduler()
    print("Testing immediate posting...")
    scheduler.post_now('linkedin')

    status = scheduler.get_schedule_status()
    print(f"\nSchedule status:")
    print(f"  Posted articles (DB): {status['posted_articles_count']}")
    print(f"  Prepared content:     {status['prepared_content_count']}")
