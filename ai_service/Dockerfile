FROM python:3.12-slim

RUN apt-get update \
    && apt-get install -y --no-install-recommends libglib2.0-0 libgl1 \
    && rm -rf /var/lib/apt/lists/*

WORKDIR /app
COPY requirements.txt ./requirements.txt
RUN pip install --no-cache-dir -r requirements.txt
COPY yolo_service.py ./yolo_service.py
COPY model ./model

ENV AI_PORT=5000
EXPOSE 5000
CMD ["python", "yolo_service.py"]
