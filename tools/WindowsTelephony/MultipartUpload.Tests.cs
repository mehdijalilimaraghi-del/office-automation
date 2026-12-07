using System;
using System.IO;
using System.Net;
using System.Net.Sockets;
using System.Text;
using System.Threading.Tasks;
public sealed class MultipartUploadFixture:IDisposable {
 readonly TcpListener listener;readonly string id;readonly bool redirect;readonly int failureStatus;
 public readonly Task<bool> Result;public readonly int Port;
 public MultipartUploadFixture(string externalId,bool redirect):this(externalId,redirect,0){}
 public MultipartUploadFixture(string externalId,bool redirect,int failureStatus){this.failureStatus=failureStatus;
  id=externalId;this.redirect=redirect;listener=new TcpListener(IPAddress.Loopback,0);listener.Start();Port=((IPEndPoint)listener.LocalEndpoint).Port;
  Result=Task.Factory.StartNew(()=>Receive(),TaskCreationOptions.LongRunning);
 }
 bool Receive(){
  using(var client=listener.AcceptTcpClient())using(var stream=client.GetStream()){
   stream.ReadTimeout=15000;stream.WriteTimeout=3000;var header=new StringBuilder();int value;
   while((value=stream.ReadByte())>=0){header.Append((char)value);if(header.Length>16384)throw new InvalidDataException("Header exceeds bound");if(header.ToString().EndsWith("\r\n\r\n"))break;}
   string text=header.ToString();if(!text.StartsWith("POST /telephony/agent/completions HTTP/1.1\r\n")||!text.Contains("Bearer "+new string('a',64)))throw new InvalidDataException("Wrong upload destination or credential");
   int length=0;foreach(string line in text.Split('\n'))if(line.StartsWith("Content-Length:",StringComparison.OrdinalIgnoreCase))length=int.Parse(line.Substring(15).Trim());
   if(length<32000||length>4000000)throw new InvalidDataException("Unexpected body size");
   if(text.IndexOf("100-continue",StringComparison.OrdinalIgnoreCase)>=0){byte[] interim=Encoding.ASCII.GetBytes("HTTP/1.1 100 Continue\r\n\r\n");stream.Write(interim,0,interim.Length);}
   byte[] body=new byte[length];int offset=0;while(offset<length){int count=stream.Read(body,offset,length-offset);if(count<=0)throw new EndOfStreamException();offset+=count;}
   string fields=Encoding.UTF8.GetString(body);
   if(!fields.Contains(id)||!fields.Contains("caller_selected_voicemail")||!System.Text.RegularExpressions.Regex.IsMatch(fields,@"name=""?caller_selected_voicemail""?[^\r\n]*\r\n(?:[^\r\n]+\r\n)*\r\n1\r\n")||!fields.Contains("audio/wav")||!fields.Contains("RIFF")||!fields.Contains("message.wav"))throw new InvalidDataException("Multipart field or audio missing");
   for(int i=0;i<2;i++)if(!System.Text.RegularExpressions.Regex.IsMatch(fields,@"name=""?participant_extensions\["+i+@"\]""?[^\r\n]*\r\n(?:[^\r\n]+\r\n)*\r\n"+(1001+i)+@"\r\n"))throw new InvalidDataException("Transferred-call participants were not encoded as form arrays");
   string json="{\"external_id\":\""+id+"\",\"record_id\":42,\"delivered\":true}";
   byte[] reply=Encoding.UTF8.GetBytes(failureStatus>=400?"HTTP/1.1 "+failureStatus+" Error\r\nContent-Length: 0\r\nConnection: close\r\n\r\n":redirect?"HTTP/1.1 302 Found\r\nLocation: http://invalid.example.test/never\r\nContent-Length: 0\r\nConnection: close\r\n\r\n":"HTTP/1.1 200 OK\r\nContent-Type: application/json\r\nContent-Length: "+Encoding.UTF8.GetByteCount(json)+"\r\nConnection: close\r\n\r\n"+json);stream.Write(reply,0,reply.Length);return true;
  }
 }
 public void Dispose(){listener.Stop();}
}
