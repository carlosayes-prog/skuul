FROM python:3.13-slim

WORKDIR /srv
COPY requirements.txt .
RUN pip install --no-cache-dir -r requirements.txt
COPY app.py .
COPY solver ./solver

ENV PYTHONUNBUFFERED=1
EXPOSE 8000

# Un worker por proceso: cada resolución ya usa varios hilos de CP-SAT.
CMD ["gunicorn", "--workers", "2", "--timeout", "660", "--bind", "0.0.0.0:8000", "app:app"]
