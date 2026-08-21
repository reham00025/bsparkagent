import os
import logging
from dotenv import load_dotenv

load_dotenv()


def _parse_image_size(raw: str, default=(1024, 1024)):
    """Parse IMAGE_SIZE env var: accepts 'WxH', 'W,H', or just 'W'."""
    try:
        if 'x' in raw:
            w, h = raw.lower().split('x', 1)
            return int(w.strip()), int(h.strip())
        if ',' in raw:
            w, h = raw.split(',', 1)
            return int(w.strip()), int(h.strip())
        side = int(raw.strip())
        return (side, side)
    except Exception:
        return default


class Config:
    # OpenAI Configuration
    OPENAI_API_KEY = os.getenv('OPENAI_API_KEY')

    # LinkedIn Configuration
    LINKEDIN_CLIENT_ID = os.getenv('LINKEDIN_CLIENT_ID')
    LINKEDIN_CLIENT_SECRET = os.getenv('LINKEDIN_CLIENT_SECRET')
    LINKEDIN_ACCESS_TOKEN = os.getenv('LINKEDIN_ACCESS_TOKEN')
    # Your LinkedIn person URN, e.g. "urn:li:person:XXXXXXXX"
    LINKEDIN_PERSON_URN = os.getenv('LINKEDIN_PERSON_URN', '')

    # Twitter / X Configuration (API v2)
    TWITTER_API_KEY = os.getenv('TWITTER_API_KEY')
    TWITTER_API_SECRET = os.getenv('TWITTER_API_SECRET')
    TWITTER_ACCESS_TOKEN = os.getenv('TWITTER_ACCESS_TOKEN')
    TWITTER_ACCESS_TOKEN_SECRET = os.getenv('TWITTER_ACCESS_TOKEN_SECRET')
    TWITTER_BEARER_TOKEN = os.getenv('TWITTER_BEARER_TOKEN')

    # Facebook / Meta Configuration
    FACEBOOK_ACCESS_TOKEN = os.getenv('FACEBOOK_ACCESS_TOKEN')
    FACEBOOK_PAGE_ID = os.getenv('FACEBOOK_PAGE_ID')

    # News Sources
    NEWS_SOURCES = [
        {
            'name': 'TechCrunch',
            'url': 'https://techcrunch.com/feed/',
            'category': 'tech'
        },
        {
            'name': 'The Verge',
            'url': 'https://www.theverge.com/rss/index.xml',
            'category': 'tech'
        },
        {
            'name': 'Wired',
            'url': 'https://www.wired.com/feed/rss',
            'category': 'tech'
        },
        {
            'name': 'Ars Technica',
            'url': 'https://feeds.arstechnica.com/arstechnica/index',
            'category': 'tech'
        },
        {
            'name': 'Engadget',
            'url': 'https://www.engadget.com/rss.xml',
            'category': 'tech'
        }
    ]

    # Posting Schedule (24-hour format)
    POSTING_SCHEDULE = {
        'linkedin': ['09:00', '12:00', '15:00', '18:00'],
        'twitter': ['08:00', '11:00', '14:00', '17:00', '20:00'],
        'facebook': ['10:00', '13:00', '16:00', '19:00']
    }

    # Content Generation Settings — all overridable via env vars
    MAX_POSTS_PER_DAY = int(os.getenv('MAX_POSTS_PER_DAY', '5'))
    POST_LENGTH_LIMIT = {
        'linkedin': 3000,
        'twitter': 280,
        'facebook': 2000
    }

    # Image Generation Settings — overridable via env vars
    IMAGE_SIZE = _parse_image_size(os.getenv('IMAGE_SIZE', '1024x1024'))
    IMAGE_STYLE = os.getenv('IMAGE_STYLE', 'modern, professional, tech-focused')

    # Database Settings
    DATABASE_URL = os.getenv('DATABASE_URL', 'sqlite:///news_agent.db')

    # Logging — overridable via env vars
    LOG_LEVEL = os.getenv('LOG_LEVEL', 'INFO')
    LOG_FILE = os.getenv('LOG_FILE', 'news_agent.log')


# Configure root logger based on config
logging.basicConfig(
    level=getattr(logging, Config.LOG_LEVEL, logging.INFO),
    handlers=[
        logging.StreamHandler(),
        logging.FileHandler(Config.LOG_FILE, encoding='utf-8'),
    ],
    format='%(asctime)s %(levelname)s %(name)s: %(message)s',
)
