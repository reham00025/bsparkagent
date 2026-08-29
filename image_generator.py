import openai
import requests
import logging
from PIL import Image, ImageDraw, ImageFont
import io
import os
from typing import Optional, Tuple
from config import Config
import base64

logger = logging.getLogger(__name__)

# DALL-E 3 only accepts specific sizes: 1024x1024, 1792x1024, 1024x1792
_DALLE3_ALLOWED = {(1024, 1024), (1792, 1024), (1024, 1792)}


def _nearest_dalle3_size(w: int, h: int) -> str:
    """Return the nearest DALL-E 3 supported size string."""
    if w == h:
        return "1024x1024"
    if w > h:
        return "1792x1024"
    return "1024x1792"


class ImageGenerator:
    def __init__(self):
        self.client = openai.OpenAI(api_key=Config.OPENAI_API_KEY)
        self.image_size = Config.IMAGE_SIZE   # (width, height) tuple
        self.style = Config.IMAGE_STYLE
        self._dalle_size_str = _nearest_dalle3_size(*self.image_size)

    # ------------------------------------------------------------------
    # Public interface
    # ------------------------------------------------------------------

    def generate_image(self, prompt: str, save_path: Optional[str] = None) -> Optional[str]:
        """Generate an image using DALL-E 3."""
        try:
            logger.info(f"Generating image with prompt: {prompt[:100]}...")

            enhanced_prompt = self._enhance_prompt(prompt)

            response = self.client.images.generate(
                model="dall-e-3",
                prompt=enhanced_prompt,
                size=self._dalle_size_str,
                quality="standard",
                n=1,
            )

            image_url = response.data[0].url

            if save_path:
                image_path = self._download_and_save_image(image_url, save_path)
                logger.info(f"Image saved to: {image_path}")
                return image_path
            return image_url

        except Exception as e:
            logger.error(f"Error generating image: {e}")
            return self._create_fallback_image(prompt, save_path)

    def optimize_for_platform(self, image_path: str, platform: str) -> Optional[str]:
        """Resize and optimise an image for a specific social platform."""
        try:
            platform_sizes = {
                'linkedin': (1200, 627),
                'twitter': (1200, 675),
                'facebook': (1200, 630),
            }
            target = platform_sizes.get(platform, (1200, 630))

            with Image.open(image_path) as img:
                optimized = img.resize(target, Image.LANCZOS)

                base, ext = os.path.splitext(image_path)
                optimized_path = f"{base}_{platform}{ext}"
                optimized.save(optimized_path, quality=95, optimize=True)
                logger.info(f"Optimized image for {platform}: {optimized_path}")
                return optimized_path

        except Exception as e:
            logger.error(f"Error optimizing image for {platform}: {e}")
            return image_path  # Return original path as fallback

    def add_text_overlay(self, image_path: str, text: str,
                         position: str = 'bottom') -> Optional[str]:
        """Add a text overlay to an image."""
        try:
            with Image.open(image_path) as img:
                draw = ImageDraw.Draw(img)

                # Try to use a truetype font; fall back to default
                try:
                    font = ImageFont.truetype("/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf", 40)
                except (IOError, OSError):
                    font = ImageFont.load_default()

                # Choose position
                img_w, img_h = img.size
                margin = 20
                if position == 'bottom':
                    y = img_h - 80 - margin
                else:
                    y = margin

                # Semi-transparent background rectangle
                text_bbox = draw.textbbox((0, 0), text, font=font)
                text_w = text_bbox[2] - text_bbox[0]
                text_h = text_bbox[3] - text_bbox[1]

                overlay = Image.new('RGBA', img.size, (0, 0, 0, 0))
                overlay_draw = ImageDraw.Draw(overlay)
                overlay_draw.rectangle(
                    [margin, y - 10, margin + text_w + 20, y + text_h + 10],
                    fill=(0, 0, 0, 180)
                )
                img = Image.alpha_composite(img.convert('RGBA'), overlay).convert('RGB')

                draw = ImageDraw.Draw(img)
                draw.text((margin + 10, y), text, font=font, fill=(255, 255, 255))

                base, ext = os.path.splitext(image_path)
                text_image_path = f"{base}_text{ext}"
                img.save(text_image_path)
                return text_image_path

        except Exception as e:
            logger.error(f"Error adding text overlay: {e}")
            return image_path

    def create_collage(self, image_paths: list, output_path: str) -> Optional[str]:
        """Create a collage from multiple images."""
        try:
            if not image_paths:
                return None

            images = [Image.open(p) for p in image_paths]
            thumb_size = (400, 300)
            thumbnails = [img.resize(thumb_size, Image.LANCZOS) for img in images]

            cols = min(3, len(thumbnails))
            rows = (len(thumbnails) + cols - 1) // cols
            collage_w = cols * thumb_size[0]
            collage_h = rows * thumb_size[1]

            collage = Image.new('RGB', (collage_w, collage_h), (255, 255, 255))

            for idx, thumb in enumerate(thumbnails):
                x = (idx % cols) * thumb_size[0]
                y = (idx // cols) * thumb_size[1]
                collage.paste(thumb, (x, y))

            _ensure_dir(output_path)
            collage.save(output_path)
            logger.info(f"Collage saved to: {output_path}")

            for img in images:
                img.close()

            return output_path

        except Exception as e:
            logger.error(f"Error creating collage: {e}")
            return None

    # ------------------------------------------------------------------
    # Private helpers
    # ------------------------------------------------------------------

    def _enhance_prompt(self, prompt: str) -> str:
        """Enhance the prompt with style guidelines."""
        return (
            f"{prompt}\n\n"
            f"Style requirements:\n"
            f"- {self.style}\n"
            f"- High quality, professional appearance\n"
            f"- Clean, modern design\n"
            f"- Suitable for social media platforms\n"
            f"- Engaging and visually appealing\n"
            f"- No text overlays (we'll add them separately)"
        ).strip()

    def _download_and_save_image(self, image_url: str, save_path: str) -> str:
        """Download and save an image from a URL."""
        resp = requests.get(image_url, timeout=30)
        resp.raise_for_status()

        # Guard: only call makedirs when there is actually a directory component
        dir_name = os.path.dirname(save_path)
        if dir_name:
            os.makedirs(dir_name, exist_ok=True)

        with open(save_path, 'wb') as f:
            f.write(resp.content)

        return save_path

    def _create_fallback_image(self, prompt: str, save_path: Optional[str]) -> Optional[str]:
        """Create a simple colored placeholder image when DALL-E fails."""
        try:
            w, h = self.image_size
            img = Image.new('RGB', (w, h), color=(41, 128, 185))   # Tech blue
            draw = ImageDraw.Draw(img)

            try:
                font = ImageFont.truetype("/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf", 24)
            except (IOError, OSError):
                font = ImageFont.load_default()

            text = "Tech News"
            bbox = draw.textbbox((0, 0), text, font=font)
            tw, th = bbox[2] - bbox[0], bbox[3] - bbox[1]
            draw.text(((w - tw) / 2, (h - th) / 2), text, fill=(255, 255, 255), font=font)

            if save_path:
                _ensure_dir(save_path)
                img.save(save_path)
                return save_path

            buf = io.BytesIO()
            img.save(buf, format='PNG')
            return base64.b64encode(buf.getvalue()).decode()

        except Exception as e:
            logger.error(f"Error creating fallback image: {e}")
            return None


def _ensure_dir(path: str) -> None:
    """Create parent directories for *path* if they don't already exist."""
    dir_name = os.path.dirname(path)
    if dir_name:
        os.makedirs(dir_name, exist_ok=True)


if __name__ == "__main__":
    generator = ImageGenerator()
    test_prompt = "Modern AI technology visualization, futuristic cityscape with holographic displays"
    result = generator.generate_image(test_prompt, "images/test_image.png")
    print(f"Generated image: {result}")
