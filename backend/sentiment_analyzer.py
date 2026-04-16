import os
import psycopg2
from textblob import TextBlob
from google import genai
from dotenv import load_dotenv

load_dotenv()

# Configuration avec le nouveau client
client = genai.Client(api_key=os.getenv("GEMINI_API_KEY"))


def get_db_connection():
    return psycopg2.connect(
        host=os.getenv("DB_HOST", "localhost"),
        database=os.getenv("DB_DATABASE", "investx_db"),
        user=os.getenv("DB_USERNAME", "postgres"),
        password=os.getenv("DB_PASSWORD")
    )


def analyze_sentiment_nlp(text):
    # Approche NLP Classique : TextBlob (Dictionnaire de mots)
    return TextBlob(text).sentiment.polarity


def analyze_sentiment_llm(text):
    prompt = f"Analyse le sentiment financier de ce titre. Réponds uniquement par un nombre entre -1 et 1 : {text}"
    try:
        # Nouvelle syntaxe pour Gemini
        response = client.models.generate_content(
            model="gemini-2.0-flash",  # Utilise Flash pour la rapidité
            contents=prompt
        )
        return float(response.text.strip())
    except Exception as e:
        print(f"Erreur LLM: {e}")
        return 0.0


def process_news():
    conn = get_db_connection()
    cur = conn.cursor()

    # On récupère les news qui n'ont pas encore été analysées
    cur.execute("SELECT id, title FROM news WHERE nlp_score IS NULL")
    rows = cur.fetchall()

    for row in rows:
        news_id, title = row

        # 1. Calcul NLP
        nlp_score = analyze_sentiment_nlp(title)

        # 2. Calcul LLM
        llm_score = analyze_sentiment_llm(title)

        # Détermination du label global
        label = "Neutral"
        if llm_score > 0.1:
            label = "Positive"
        elif llm_score < -0.1:
            label = "Negative"

        # Mise à jour en base de données
        cur.execute("""
            UPDATE news
            SET nlp_score = %s, llm_score = %s, sentiment_label = %s
            WHERE id = %s
        """, (nlp_score, llm_score, label, news_id))

    conn.commit()
    cur.close()
    conn.close()
    print(f"Analyse terminée pour {len(rows)} articles.")


if __name__ == "__main__":
    process_news()
