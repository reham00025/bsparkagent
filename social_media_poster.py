"""
social_media_poster.py
----------------------
Posts content to LinkedIn (UGC Posts API v2), Twitter/X (API v2 via tweepy.Client),
and Facebook (Graph API v18).

All credentials are read from config.Config which in turn reads from environment
variables / .env file.  No credentials are hard-coded here.
"""

import logging
import requests
import json
import os
from typing import Dict, Optional
from datetime import datetime
import time

import tweepy

from config import Config

logger = logging.getLogger(__name__)


# ---------------------------------------------------------------------------
# LinkedIn
# ---------------------------------------------------------------------------

class LinkedInPoster:
    """Posts text and image content via the LinkedIn UGC Posts API v2."""

    API_URL = "https://api.linkedin.com/v2"

    def __init__(self):
        self.access_token = Config.LINKEDIN_ACCESS_TOKEN
        # Person URN is required: "urn:li:person:XXXXXXXX"
        self.person_urn = Config.LINKEDIN_PERSON_URN

    # ---- public ----

    def post_content(self, post_data: Dict, image_path: Optional[str] = None) -> bool:
        """Post content to LinkedIn; attach an image when image_path is given."""
        if not self.access_token:
            logger.warning("LinkedIn access token not set — skipping")
            return False
        if not self.person_urn:
            logger.warning("LINKEDIN_PERSON_URN not set — skipping LinkedIn post")
            return False

        try:
            logger.info("Posting to LinkedIn...")
            post_text = self._format_post_text(post_data)

            payload: Dict = {
                "author": self.person_urn,
                "lifecycleState": "PUBLISHED",
                "specificContent": {
                    "com.linkedin.ugc.ShareContent": {
                        "shareCommentary": {"text": post_text},
                        "shareMediaCategory": "NONE"
                    }
                },
                "visibility": {
                    "com.linkedin.ugc.MemberNetworkVisibility": "PUBLIC"
                }
            }

            if image_path and os.path.isfile(image_path):
                image_urn = self._upload_image(image_path)
                if image_urn:
                    sc = payload["specificContent"]["com.linkedin.ugc.ShareContent"]
                    sc["shareMediaCategory"] = "IMAGE"
                    sc["media"] = [{
                        "status": "READY",
                        "description": {"text": "Tech news image"},
                        "media": image_urn,
                        "title": {"text": "Tech News"}
                    }]

            headers = self._auth_headers()
            response = requests.post(
                f"{self.API_URL}/ugcPosts",
                headers=headers,
                json=payload,
                timeout=30
            )

            if response.status_code == 201:
                logger.info("Successfully posted to LinkedIn")
                return True

            logger.error(f"LinkedIn API error {response.status_code}: {response.text}")
            return False

        except Exception as e:
            logger.error(f"Error posting to LinkedIn: {e}")
            return False

    # ---- private ----

    def _auth_headers(self) -> Dict:
        return {
            "Authorization": f"Bearer {self.access_token}",
            "Content-Type": "application/json",
            "X-Restli-Protocol-Version": "2.0.0"
        }

    def _format_post_text(self, post_data: Dict) -> str:
        text = post_data.get('post_text', '')
        hashtags = ' '.join(post_data.get('hashtags', []))
        cta = post_data.get('call_to_action', '')
        full = f"{text}\n\n{hashtags}\n\n{cta}".strip()
        return full[:3000]   # LinkedIn hard limit

    def _upload_image(self, image_path: str) -> Optional[str]:
        """
        Three-step LinkedIn image upload:
          1. Register upload → get upload URL + asset URN
          2. PUT the image binary to the upload URL
          3. Return the asset URN for use in the post payload
        """
        try:
            headers = self._auth_headers()

            # Step 1 — register
            register_payload = {
                "registerUploadRequest": {
                    "recipes": ["urn:li:digitalmediaRecipe:feedshare-image"],
                    "owner": self.person_urn,
                    "serviceRelationships": [{
                        "relationshipType": "OWNER",
                        "identifier": "urn:li:userGeneratedContent"
                    }]
                }
            }

            reg_resp = requests.post(
                f"{self.API_URL}/assets?action=registerUpload",
                headers=headers,
                json=register_payload,
                timeout=30
            )

            if reg_resp.status_code != 200:
                logger.error(f"LinkedIn register-upload error: {reg_resp.status_code} {reg_resp.text}")
                return None

            reg_data = reg_resp.json()
            value = reg_data.get('value', {})
            upload_url = (
                value.get('uploadMechanism', {})
                .get('com.linkedin.digitalmedia.uploading.MediaUploadHttpRequest', {})
                .get('uploadUrl')
            )
            asset_urn = value.get('asset')

            if not upload_url or not asset_urn:
                logger.error("Could not parse LinkedIn upload URL or asset URN")
                return None

            # Step 2 — upload binary
            with open(image_path, 'rb') as f:
                image_data = f.read()

            upload_headers = {
                "Authorization": f"Bearer {self.access_token}",
                "Content-Type": "application/octet-stream"
            }
            upload_resp = requests.put(upload_url, data=image_data,
                                       headers=upload_headers, timeout=60)

            if upload_resp.status_code not in (200, 201):
                logger.error(f"LinkedIn image upload error: {upload_resp.status_code}")
                return None

            logger.info(f"LinkedIn image uploaded: {asset_urn}")
            return asset_urn

        except Exception as e:
            logger.error(f"Error uploading image to LinkedIn: {e}")
            return None


# ---------------------------------------------------------------------------
# Twitter / X — API v2
# ---------------------------------------------------------------------------

class TwitterPoster:
    """Posts tweets (with optional media) using Twitter API v2 via tweepy.Client."""

    def __init__(self):
        self.bearer_token = Config.TWITTER_BEARER_TOKEN
        self.api_key = Config.TWITTER_API_KEY
        self.api_secret = Config.TWITTER_API_SECRET
        self.access_token = Config.TWITTER_ACCESS_TOKEN
        self.access_token_secret = Config.TWITTER_ACCESS_TOKEN_SECRET

        # API v2 client for tweet creation
        self.client: Optional[tweepy.Client] = None
        # API v1.1 client — needed only for media upload (v2 media upload not yet GA)
        self.api_v1: Optional[tweepy.API] = None

        self._init_clients()

    def _init_clients(self):
        """Initialise tweepy v2 Client (and optionally v1 API for media upload)."""
        try:
            if self.api_key and self.api_secret and self.access_token and self.access_token_secret:
                self.client = tweepy.Client(
                    bearer_token=self.bearer_token,
                    consumer_key=self.api_key,
                    consumer_secret=self.api_secret,
                    access_token=self.access_token,
                    access_token_secret=self.access_token_secret,
                    wait_on_rate_limit=True
                )

                # Keep v1 API alive only for media_upload (still required)
                auth = tweepy.OAuth1UserHandler(
                    self.api_key, self.api_secret,
                    self.access_token, self.access_token_secret
                )
                self.api_v1 = tweepy.API(auth, wait_on_rate_limit=True)

                logger.info("Twitter API v2 client initialised")
            else:
                logger.warning("Twitter credentials incomplete — Twitter poster disabled")
        except Exception as e:
            logger.error(f"Error initialising Twitter client: {e}")

    def post_content(self, post_data: Dict, image_path: Optional[str] = None) -> bool:
        """Create a tweet, optionally attaching an image."""
        if not self.client:
            logger.warning("Twitter client not initialised — skipping")
            return False

        try:
            logger.info("Posting to Twitter...")
            tweet_text = self._format_post_text(post_data)

            media_ids = None
            if image_path and os.path.isfile(image_path) and self.api_v1:
                try:
                    media = self.api_v1.media_upload(filename=image_path)
                    media_ids = [media.media_id]
                    logger.info(f"Uploaded media to Twitter: {media.media_id}")
                except Exception as e:
                    logger.warning(f"Could not upload image to Twitter: {e}")

            # Use API v2 create_tweet
            kwargs: Dict = {"text": tweet_text}
            if media_ids:
                kwargs["media_ids"] = media_ids

            response = self.client.create_tweet(**kwargs)

            if response.data and response.data.get('id'):
                logger.info(f"Successfully posted to Twitter: tweet id {response.data['id']}")
                return True

            logger.error(f"Twitter post returned unexpected response: {response}")
            return False

        except tweepy.TweepyException as e:
            logger.error(f"Twitter API error: {e}")
            return False
        except Exception as e:
            logger.error(f"Error posting to Twitter: {e}")
            return False

    def _format_post_text(self, post_data: Dict) -> str:
        text = post_data.get('post_text', '')
        hashtags = ' '.join(post_data.get('hashtags', []))
        full = f"{text}\n\n{hashtags}"

        if len(full) > 280:
            available = 280 - len(hashtags) - 3
            full = f"{text[:available]}...\n\n{hashtags}"

        return full[:280]


# ---------------------------------------------------------------------------
# Facebook / Meta
# ---------------------------------------------------------------------------

class FacebookPoster:
    """Posts to a Facebook Page using the Graph API v18."""

    GRAPH_URL = "https://graph.facebook.com/v18.0"

    def __init__(self):
        self.access_token = Config.FACEBOOK_ACCESS_TOKEN
        self.page_id = Config.FACEBOOK_PAGE_ID

    def post_content(self, post_data: Dict, image_path: Optional[str] = None) -> bool:
        if not self.access_token:
            logger.warning("Facebook access token not set — skipping")
            return False
        if not self.page_id:
            logger.warning("FACEBOOK_PAGE_ID not set — skipping Facebook post")
            return False

        try:
            logger.info("Posting to Facebook...")
            post_text = self._format_post_text(post_data)

            if image_path and os.path.isfile(image_path):
                return self._post_with_image(post_text, image_path)
            return self._post_text_only(post_text)

        except Exception as e:
            logger.error(f"Error posting to Facebook: {e}")
            return False

    def _post_text_only(self, message: str) -> bool:
        response = requests.post(
            f"{self.GRAPH_URL}/{self.page_id}/feed",
            data={"message": message, "access_token": self.access_token},
            timeout=30
        )
        if response.status_code == 200:
            logger.info("Successfully posted to Facebook (text only)")
            return True
        logger.error(f"Facebook API error {response.status_code}: {response.text}")
        return False

    def _post_with_image(self, message: str, image_path: str) -> bool:
        with open(image_path, 'rb') as image_file:
            response = requests.post(
                f"{self.GRAPH_URL}/{self.page_id}/photos",
                data={"message": message, "access_token": self.access_token},
                files={"source": image_file},
                timeout=60
            )
        if response.status_code == 200:
            logger.info("Successfully posted to Facebook (with image)")
            return True
        logger.error(f"Facebook API error {response.status_code}: {response.text}")
        return False

    def _format_post_text(self, post_data: Dict) -> str:
        text = post_data.get('post_text', '')
        hashtags = ' '.join(post_data.get('hashtags', []))
        cta = post_data.get('call_to_action', '')
        return f"{text}\n\n{hashtags}\n\n{cta}".strip()[:2000]


# ---------------------------------------------------------------------------
# Orchestrator
# ---------------------------------------------------------------------------

class SocialMediaPoster:
    """Routes posts to all configured social platforms."""

    def __init__(self):
        self.linkedin_poster = LinkedInPoster()
        self.twitter_poster = TwitterPoster()
        self.facebook_poster = FacebookPoster()

    def post_to_all_platforms(
        self,
        post_data: Dict,
        image_path: Optional[str] = None
    ) -> Dict[str, bool]:
        """Post to all configured platforms; returns per-platform success map."""
        results: Dict[str, bool] = {}

        if Config.LINKEDIN_ACCESS_TOKEN:
            results['linkedin'] = self.linkedin_poster.post_content(post_data, image_path)
        else:
            logger.warning("LinkedIn not configured")
            results['linkedin'] = False

        if Config.TWITTER_API_KEY and Config.TWITTER_ACCESS_TOKEN:
            results['twitter'] = self.twitter_poster.post_content(post_data, image_path)
        else:
            logger.warning("Twitter not configured")
            results['twitter'] = False

        if Config.FACEBOOK_ACCESS_TOKEN and Config.FACEBOOK_PAGE_ID:
            results['facebook'] = self.facebook_poster.post_content(post_data, image_path)
        else:
            logger.warning("Facebook not configured")
            results['facebook'] = False

        successful = sum(results.values())
        logger.info(f"Posted to {successful}/{len(results)} platforms successfully")
        return results

    def post_to_platform(
        self,
        platform: str,
        post_data: Dict,
        image_path: Optional[str] = None
    ) -> bool:
        """Post content to one specific platform."""
        dispatch = {
            'linkedin': self.linkedin_poster.post_content,
            'twitter': self.twitter_poster.post_content,
            'facebook': self.facebook_poster.post_content,
        }
        handler = dispatch.get(platform)
        if handler is None:
            logger.error(f"Unknown platform: {platform}")
            return False
        return handler(post_data, image_path)

    def schedule_post(
        self,
        platform: str,
        post_data: Dict,
        image_path: Optional[str] = None,
        scheduled_time: Optional[datetime] = None
    ) -> bool:
        """
        Schedule a post.  For now posts immediately; replace with Celery/APScheduler
        or a cloud task queue for true async scheduling.
        """
        if scheduled_time:
            delay = (scheduled_time - datetime.now()).total_seconds()
            if delay > 0:
                logger.info(
                    f"Scheduling post for {platform} in {int(delay)}s "
                    f"(immediate fallback active)"
                )
        return self.post_to_platform(platform, post_data, image_path)


if __name__ == "__main__":
    poster = SocialMediaPoster()
    test_post = {
        'post_text': '🚀 Exciting news in the tech world! AI continues to revolutionize industries.',
        'hashtags': ['#TechNews', '#AI', '#Innovation'],
        'call_to_action': 'What do you think? Share your thoughts below! 👇'
    }
    results = poster.post_to_all_platforms(test_post)
    print("Posting results:", results)
