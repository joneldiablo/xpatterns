FROM python:3.12-slim

WORKDIR /app
COPY . /app

CMD ["python3", "-m", "unittest", "discover", "-s", "tests/python", "-p", "test_*.py"]
